<?php

namespace MMG\ExpressionEngineMcp;

final class Content
{
    // The projections are explicit so new EE fields cannot silently become public API.
    private const SITE_MODELS = [
        'ChannelEntry' => ['entry_id', 'title', 'url_title', 'channel_id', 'status', 'entry_date', 'edit_date'],
        'Channel' => ['channel_id', 'channel_name', 'channel_title', 'channel_description', 'channel_url'],
        'ChannelField' => ['field_id', 'field_name', 'field_label', 'field_instructions', 'field_type', 'field_required'],
        'ChannelFieldGroup' => ['group_id', 'group_name'],
        'Category' => ['cat_id', 'cat_name', 'cat_url_title', 'cat_description', 'group_id', 'parent_id'],
        'CategoryGroup' => ['group_id', 'group_name', 'sort_order'],
        'Template' => ['template_id', 'template_name', 'template_type', 'group_id', 'edit_date', 'allow_php'],
        'TemplateGroup' => ['group_id', 'group_name', 'group_order', 'is_site_default'],
        'GlobalVariable' => ['variable_id', 'variable_name', 'edit_date'],
        'Snippet' => ['snippet_id', 'snippet_name', 'edit_date'],
        'File' => ['file_id', 'file_name', 'title', 'mime_type', 'upload_location_id', 'description'],
        'UploadDestination' => ['id', 'name', 'allowed_types'],
    ];

    private const INSTALLATION_MODELS = [
        'Module' => ['module_id', 'module_name', 'module_version', 'has_cp_backend'],
        'Fieldtype' => ['fieldtype_id', 'name', 'version'],
        'Extension' => ['extension_id', 'class', 'method', 'hook', 'version', 'enabled'],
    ];

    private const DETAIL = [
        'Template' => 'template_data',
        'GlobalVariable' => 'variable_data',
        'Snippet' => 'snippet_contents',
    ];

    public const EDITABLE = [
        'ChannelEntry' => ['title', 'status'],
        'Channel' => ['channel_description'],
        'ChannelField' => ['field_label', 'field_instructions'],
        'Category' => ['cat_name', 'cat_description'],
        'Template' => ['template_data', 'template_notes'],
    ];

    public static function types(): array
    {
        return array_keys(self::SITE_MODELS + self::INSTALLATION_MODELS);
    }

    public function listing(string $type, int $offset, int $limit, ?int $channelId, string $title): array
    {
        $fields = $this->fields($type);
        $query = $this->query($type)->order($fields[0], 'asc')->offset($offset)->limit($limit + 1);
        if ($channelId !== null || $title !== '') {
            if ($type !== 'ChannelEntry') {
                throw new \DomainException('Channel and title filters apply to entries.');
            }
            if ($channelId !== null) {
                $query->filter('channel_id', $channelId);
            }
            if ($title !== '') {
                $query->filter('title', $title);
            }
        }
        $rows = [];
        foreach ($query->all() as $model) {
            $rows[] = $this->project($model, $fields);
        }
        $next = count($rows) > $limit ? $offset + $limit : null;
        return ['items' => array_slice($rows, 0, $limit), 'next_offset' => $next];
    }

    public function detail(string $type, int $id, bool $includeSource = false): array
    {
        $model = $this->find($type, $id);
        $fields = $this->fields($type);
        if ($includeSource && isset(self::DETAIL[$type])) {
            $fields[] = self::DETAIL[$type];
        }
        if ($includeSource && $type === 'Template') {
            $fields[] = 'template_notes';
        }
        $result = $this->project($model, $fields);
        if ($type === 'ChannelEntry') {
            $result['available_statuses'] = $this->entryStatuses($model);
            $result['fields'] = array_values($this->entryFields($model));
        }
        return $result;
    }

    public function update(string $type, int $id, array $expected, array $changes): array
    {
        $allowed = self::EDITABLE[$type] ?? [];
        if (!$allowed || !$changes || array_diff_key($expected, $changes) || array_diff_key($changes, $expected)) {
            throw new \DomainException('Supply expected and new values for the same fields.');
        }
        foreach ($changes as $field => $value) {
            if (!is_string($value) || strlen($value) > 200000 || ($expected[$field] !== null && !is_string($expected[$field]))) {
                throw new \DomainException('Supply text values. An expected value can also be null.');
            }
        }

        $db = ee()->db;
        $lock = hash('sha256', $db->database . ':mmg-mcp:' . $type . ':' . $id);
        if ((int) $db->query('SELECT GET_LOCK(?, 5) AS acquired', [$lock])->row('acquired') !== 1) {
            throw new \RuntimeException('Another edit is in progress. Try again.');
        }
        try {
            $model = $this->find($type, $id);
            $entryFields = [];
            if ($type === 'ChannelEntry') {
                $entryFields = $this->entryFields($model);
                $allowed = array_merge($allowed, array_keys(array_filter($entryFields, static function ($field) {
                    return $field['editable'];
                })));
            }
            if (array_diff(array_keys($changes), $allowed)) {
                throw new \DomainException('The requested fields are unavailable for editing on this item.');
            }
            $before = $this->project($model, array_keys($changes));
            foreach ($before as $field => $value) {
                if ($value !== $expected[$field]) {
                    throw new \DomainException('The item changed. Read its current values before editing.');
                }
            }
            if ($type === 'ChannelEntry' && isset($changes['status'])) {
                $statuses = $this->entryStatuses($model);
                if (!in_array($changes['status'], $statuses, true)) {
                    throw new \DomainException('The status is unavailable for this channel.');
                }
                // A bearer edit connection authorizes assigned statuses independently of a CP login.
                $model->getCustomField('status')->setItem('field_list_items', array_combine($statuses, $statuses));
            }
            if ($type === 'Template' && isset($changes['template_data'])
                && ($model->allow_php === 'y' || strpos($changes['template_data'], '<?') !== false)) {
                throw new \DomainException('This tool supports template markup without PHP.');
            }
            foreach ($changes as $field => $value) {
                if ($type !== 'Template' || $field !== 'template_data') {
                    $rich = in_array($entryFields[$field]['type'] ?? '', ['rte', 'textarea'], true);
                    $changes[$field] = EditorialText::check($value, $rich);
                }
            }
            $model->set($changes);
            // Checking a field's existing short name invokes a CP-only reserved-name service.
            // This path can change the label and instructions only.
            $validation = $type === 'ChannelField'
                ? ee('Validation')->make(array_intersect_key($model->getValidationRules(), $changes))->validate($changes)
                : $model->validate();
            if (!$validation->isValid()) {
                $fields = implode(', ', array_keys($validation->getFailed()));
                throw new \DomainException('ExpressionEngine rejected these fields: ' . $fields);
            }
            if (in_array($type, ['ChannelEntry', 'Template'], true)) {
                $model->edit_date = time();
            }
            $this->save($type, $model, $before, $changes);
            return ['id' => $id, 'before' => $before, 'after' => $this->project($model, array_keys($changes))];
        } finally {
            $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function save(string $type, $model, array $before, array $changes): void
    {
        $db = ee()->db;
        if ($type === 'Channel') {
            // EE6's Channel save builds a CP-only jump menu. A description edit only needs
            // the conditional field update and the cache invalidation that save would perform.
            if ($before === $changes) {
                return;
            }
            $saved = $db->where('channel_id', $model->getId())->where('site_id', $model->site_id)
                ->where('channel_description', $before['channel_description'])->update('channels', $changes);
            if (!$saved || $db->affected_rows() !== 1) {
                throw new \RuntimeException('The channel changed during this edit.');
            }
            ee()->cache->file->delete('/jumpmenu/');
            return;
        }

        if (!$db->trans_begin()) {
            throw new \RuntimeException('Could not start the edit.');
        }
        try {
            $model->save();
            if ($type === 'Template') {
                $model->saveNewTemplateRevision();
            }
            if (!$db->trans_status() || !$db->trans_commit()) {
                throw new \RuntimeException('Could not commit the edit.');
            }
        } catch (\Throwable $error) {
            $db->trans_rollback();
            throw $error;
        }
    }

    private function fields(string $type): array
    {
        if (!in_array($type, self::types(), true)) {
            throw new \DomainException('Unsupported content type.');
        }
        return self::SITE_MODELS[$type] ?? self::INSTALLATION_MODELS[$type];
    }

    private function entryStatuses($entry): array
    {
        return $entry->Channel->Statuses->pluck('status') ?: ['open', 'closed'];
    }

    private function entryFields($entry): array
    {
        $fields = [];
        foreach ($entry->Channel->getAllCustomFields() as $field) {
            $key = 'field_id_' . $field->getId();
            $row = ['key' => $key, 'label' => $field->field_label, 'type' => $field->field_type, 'editable' => false];
            if (in_array($field->field_type, ['text', 'textarea', 'rte'], true) && $entry->hasCustomField($key)) {
                $row['value'] = $entry->$key;
                $row['editable'] = $row['value'] === null || is_string($row['value']);
            }
            $fields[$key] = $row;
        }
        return $fields;
    }

    private function query(string $type)
    {
        $this->fields($type);
        $query = ee('Model')->get($type);
        if (isset(self::SITE_MODELS[$type])) {
            $query->filter('site_id', (int) ee()->config->item('site_id'));
        }
        return $query;
    }

    private function find(string $type, int $id)
    {
        $model = $this->query($type)->filter($this->fields($type)[0], $id)->first();
        if (!$model) {
            throw new \DomainException('No matching item on this site.');
        }
        return $model;
    }

    private function project($model, array $fields): array
    {
        $result = [];
        foreach ($fields as $field) {
            $result[$field] = $model->$field;
        }
        return $result;
    }
}
