<?php

namespace MMG\ExpressionEngineMcp;

final class SiteSettings
{
    private const CHOICES = [
        'new_version_check' => ['y', 'n'],
        'date_format' => ['%n/%j/%Y', '%j/%n/%Y', '%j-%n-%Y', '%Y-%m-%d'],
        'time_format' => ['24', '12'],
        'include_seconds' => ['y', 'n'],
        'enable_emoticons' => ['y', 'n'],
        'auto_assign_cat_parents' => ['y', 'n'],
        'new_posts_clear_caches' => ['y', 'n'],
        'enable_comments' => ['y', 'n'],
    ];

    public static function keys(): array
    {
        return array_merge(['default_site_timezone'], array_keys(self::CHOICES));
    }

    public function read(): array
    {
        $values = [];
        foreach (self::keys() as $key) {
            $values[$key] = (string) ee()->config->item($key, '', true);
        }
        return ['site_id' => (int) ee()->config->item('site_id'), 'settings' => $values];
    }

    public function update(string $key, string $expected, string $value): array
    {
        $choices = $key === 'default_site_timezone' ? \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC)
            : (self::CHOICES[$key] ?? []);
        if (!in_array($value, $choices, true)) {
            throw new \DomainException('Choose a supported setting and a valid value.');
        }

        $config = ee()->config;
        $siteId = (int) $config->item('site_id');
        $db = ee()->db;
        $lock = hash('sha256', $db->database . ':mmg-mcp:settings:' . $siteId);
        if ((int) $db->query('SELECT GET_LOCK(?, 5) AS acquired', [$lock])->row('acquired') !== 1) {
            throw new \RuntimeException('Another settings edit is in progress.');
        }
        try {
            if (!$db->table_exists('config') || ee('Model')->get('Config')
                ->filter('site_id', 0)->filter('key', $key)->first()) {
                throw new \DomainException('Edit this installation-wide or legacy setting in ExpressionEngine.');
            }
            $current = $config->site_prefs('', $siteId, false);
            if ((int) ($current['site_id'] ?? 0) !== $siteId || (string) ($current[$key] ?? '') !== $expected) {
                throw new \DomainException('The setting changed. Read its current value before editing.');
            }
            if ($expected !== $value) {
                $this->save($key, $value, $siteId);
            }
            return ['site_id' => $siteId, 'key' => $key, 'before' => $expected, 'after' => $value];
        } finally {
            $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function save(string $key, string $value, int $siteId): void
    {
        $db = ee()->db;
        $config = ee()->config;
        if (!$db->trans_begin()) {
            throw new \RuntimeException('Could not start the settings edit.');
        }
        try {
            if ($config->update_site_prefs([$key => $value], [$siteId]) || !$db->trans_status()) {
                throw new \RuntimeException('ExpressionEngine rejected the settings edit.');
            }
            $current = $config->site_prefs('', $siteId, false);
            if ((string) ($current[$key] ?? '') !== $value) {
                throw new \DomainException('The setting is controlled by an ExpressionEngine configuration override.');
            }
            if (!$db->trans_commit()) {
                throw new \RuntimeException('Could not commit the settings edit.');
            }
        } catch (\Throwable $error) {
            $db->trans_rollback();
            throw $error;
        }
    }
}
