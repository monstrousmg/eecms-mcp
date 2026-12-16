import React, { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { ArrowUp, CloudDownload, Copy, Download, FileText, Folder, GitBranch, Images, KeyRound, Plus, Upload } from 'lucide-react';
import { Toaster, toast } from 'sonner';
import {
  ActionMenu, Actions, Button, Cell, CheckboxField, Empty, Field, Form, Input,
  Modal, Notice, Pager, Row, Section, SelectField, Table, Textarea, iconClass,
} from './components';

const scopes = [
  ['read', 'Read content'],
  ['edit', 'Edit content'],
  ['edit_templates', 'Edit template source'],
  ['files_read', 'Read EE media'],
  ['files_upload', 'Upload images'],
  ['site_files_read', 'Read site files'],
  ['site_files_edit', 'Edit supported site files'],
  ['manage_connections', 'Manage connections'],
  ['super_admin', 'Super Admin'],
];

const sections = [
  ['connections', 'Connections', KeyRound],
  ['siteFiles', 'Site Files', Folder],
  ['media', 'EE Media', Images],
  ['updates', 'GitHub Updates', CloudDownload],
];

const numeric = new Intl.NumberFormat();
const date = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZone: 'UTC' });
const textLink = 'mmg-inline-flex mmg-items-center mmg-gap-2 mmg-font-medium mmg-text-zinc-900 mmg-no-underline hover:mmg-underline dark:mmg-text-zinc-100';
const dim = 'mmg-block mmg-border-0 mmg-bg-transparent mmg-p-0 mmg-text-xs mmg-text-zinc-600 dark:mmg-text-zinc-400';

function urlWith(url, params) {
  const values = new URLSearchParams(params).toString();
  return values ? url + (url.includes('?') ? '&' : '?') + values : url;
}

function childRoute(url, id) {
  const [route, ...query] = url.split('&');
  return [route + '/' + encodeURIComponent(id), ...query].join('&');
}

function Hidden({ name, value }) { return <input type="hidden" name={name} value={value} />; }

function Clipboard({ value, label }) {
  return <Button onClick={async () => {
    try {
      await navigator.clipboard.writeText(value);
      toast.success(label + ' copied');
    } catch {
      toast.error('Copy failed. Select and copy the value.');
    }
  }}><Copy className={iconClass} />Copy</Button>;
}

function ValueBox({ label, value }) {
  return <div className="mmg-flex mmg-max-w-2xl mmg-items-start mmg-gap-3">
    <code aria-label={label} className="mmg-min-w-0 mmg-flex-1 mmg-break-all mmg-rounded-md mmg-border mmg-border-solid mmg-border-zinc-200 mmg-bg-zinc-50 mmg-px-3 mmg-py-2 mmg-text-xs dark:mmg-border-zinc-700 dark:mmg-bg-zinc-950">{value}</code>
    <Clipboard label={label} value={value} />
  </div>;
}

function ConnectionStatus({ row }) {
  let status = 'Active';
  if (row.revoked_at != null) status = 'Revoked';
  else if (Number(row.expires_at) * 1000 <= Date.now()) status = 'Expired';
  const color = {
    Active: 'mmg-bg-emerald-50 mmg-text-emerald-800 dark:mmg-bg-emerald-950 dark:mmg-text-emerald-200',
    Expired: 'mmg-bg-amber-50 mmg-text-amber-900 dark:mmg-bg-amber-950 dark:mmg-text-amber-100',
    Revoked: 'mmg-bg-zinc-100 mmg-text-zinc-700 dark:mmg-bg-zinc-800 dark:mmg-text-zinc-300',
  };
  return <span className={'mmg-inline-flex mmg-rounded-md mmg-px-2 mmg-py-1 mmg-text-xs mmg-font-medium ' + color[status]}>{status}</span>;
}

function Connections({ data, urls, csrf }) {
  const [connectionAction, setConnectionAction] = useState(null);
  const [selectedScope, setSelectedScope] = useState('read');
  const dismiss = () => setConnectionAction(null);
  const rotation = connectionAction?.mode === 'rotate';
  return <>
    <Section title="MCP endpoint"><ValueBox label="Endpoint" value={data.endpoint} /></Section>
    {data.fresh?.token && <Section title="New bearer token" detail="Store this token now. It is shown once.">
      <ValueBox label="Bearer token" value={data.fresh.token} />
    </Section>}
    <Section title="Create connection" id="new-connection" detail="Choose the minimum permissions the client needs.">
      <Form action={data.formAction} csrf={csrf}>
        <Hidden name="operation" value="create" />
        <div className="mmg-grid mmg-gap-4 sm:mmg-grid-cols-3">
          <Field label="Label">{id => <Input id={id} name="label" type="text" maxLength={80} required />}</Field>
          <Field label="Scope">{id => <SelectField id={id} name="scope" current="read" items={scopes} onChange={setSelectedScope} />}</Field>
          <Field label="Expires in days">{id => <Input id={id} name="days" type="number" min="1" max="365" defaultValue="30" required />}</Field>
        </div>
        {selectedScope === 'super_admin' && <Notice>
          This connection is tied to your ExpressionEngine account and grants access to all supported MCP tools and site settings.
        </Notice>}
        <Actions>
          <Button asChild><a href={urls.connections}>Cancel</a></Button>
          <Button type="submit" variant="primary"><Plus className={iconClass} />Create connection</Button>
        </Actions>
      </Form>
    </Section>
    <Section title="Existing connections">
      {data.rows.length ? <Table columns={[[ 'Connection' ], [ 'Scope' ], [ 'Expires (UTC)' ], [ 'Status' ], [ 'Actions', true ]]}>
        {data.rows.map(row => <Row key={row.id}>
          <Cell><strong>{row.label}</strong><code className={dim}>{row.id}</code>
            {row.owner_member_id != null && <span className={dim}>Member #{row.owner_member_id}</span>}
          </Cell>
          <Cell>{scopes.find(([value]) => value === row.scope)?.[1] ?? row.scope}</Cell>
          <Cell>{date.format(Number(row.expires_at) * 1000)}</Cell>
          <Cell><ConnectionStatus row={row} /></Cell>
          <Cell numeric>{row.revoked_at == null && <ActionMenu label={'Actions for ' + row.label} actions={[
            ...(row.scope !== 'super_admin' || Number(row.owner_member_id) === data.memberId
              ? [{ label: 'Rotate token', onSelect: () => setConnectionAction({ row, mode: 'rotate' }) }] : []),
            { label: 'Revoke connection', onSelect: () => setConnectionAction({ row, mode: 'revoke' }) },
          ]} />}</Cell>
        </Row>)}
      </Table> : <Empty icon={KeyRound} title="No connections on this page"
        action={<Button asChild><a href="#new-connection">Create a connection</a></Button>} />}
      <Pager previous={data.offset > 0 && urlWith(urls.connections, { offset: Math.max(0, data.offset - 100) })}
        next={data.rows.length === 100 && urlWith(urls.connections, { offset: data.offset + 100 })} />
    </Section>
    {connectionAction && <Modal open={true} onOpenChange={open => { if (!open) dismiss(); }}
      title={rotation ? 'Rotate token' : 'Revoke connection'}
      description={rotation ? 'The current token stops working as soon as its replacement is issued.' : 'This connection loses access immediately.'}>
      <Form action={data.formAction} csrf={csrf}>
        <Hidden name="operation" value={connectionAction.mode} />
        <Hidden name="connection_id" value={connectionAction.row.id} />
        {rotation && <Field label="New expiry in days">{id => <Input id={id} name="days" type="number" min="1" max="365" defaultValue="30" required />}</Field>}
        <Actions><Button onClick={dismiss}>Cancel</Button><Button type="submit" variant={rotation ? 'primary' : 'danger'}>
          {rotation ? 'Rotate token' : 'Revoke connection'}
        </Button></Actions>
      </Form>
    </Modal>}
  </>;
}

function Media({ data, urls, csrf }) {
  const id = data.listing?.destination.id;
  const root = data.destinationOffset;
  const options = data.destinations.items.map(item => [String(item.id), item.name]);
  if (id && !options.some(([value]) => value === String(id))) {
    options.unshift([String(id), data.listing.destination.name]);
  }
  const destUrl = (destination, offset) => urlWith(urls.media, { destination, destination_offset: root, ...(offset && { offset }) });
  return <>
    <Section title="Upload destination">
      {options.length ? <div className="mmg-max-w-2xl">
        <Field label="Directory">{controlId => <SelectField
          id={controlId} current={id ? String(id) : 'unselected'} items={id ? options : [['unselected', 'Choose a directory'], ...options]}
          onChange={value => { if (value !== 'unselected') window.location.assign(destUrl(value)); }} />}</Field>
      </div> : <Empty icon={Images} title="No upload destinations on this page" />}
      <Pager previous={root > 0 && urlWith(urls.media, { destination_offset: Math.max(0, root - 50) })}
        next={data.destinations.next_offset !== null && urlWith(urls.media, { destination_offset: data.destinations.next_offset })} />
    </Section>
    {data.listing && <>
      <Section title="Upload image" id="upload-image">
        <Form action={destUrl(id)} csrf={csrf} upload>
          <Field label="Image" hint="JPEG, PNG, or WebP up to 4 MiB">{(controlId, hint) => <Input
            id={controlId} aria-describedby={hint} name="image" type="file" accept="image/jpeg,image/png,image/webp" className="mmg-h-auto mmg-py-2" required />}</Field>
          <Actions>
            <Button type="reset">Cancel</Button>
            <Button type="submit" variant="primary"><Upload className={iconClass} />Upload image</Button>
          </Actions>
        </Form>
      </Section>
      <Section title={data.listing.destination.name}>
        {data.listing.items.length ? <Table columns={[[ 'File' ], [ 'Type' ], [ 'Size', true ]]}>
          {data.listing.items.map(item => <Row key={item.id}>
            <Cell><a className={textLink} href={childRoute(urls.editFile, item.id)}><FileText className={iconClass} />{item.name}</a></Cell>
            <Cell>{item.mime_type}</Cell>
            <Cell numeric>{numeric.format(item.bytes)} B</Cell>
          </Row>)}
        </Table> : <Empty icon={Images} title="No registered files in this destination" action={<Button asChild><a href="#upload-image">Upload image</a></Button>} />}
        <Pager previous={data.offset > 0 && destUrl(id, Math.max(0, data.offset - 50))}
          next={data.listing.next_offset !== null && destUrl(id, data.listing.next_offset)} />
      </Section>
    </>}
  </>;
}

function SiteFiles({ data, urls, csrf }) {
  const base = { root: data.root, path: data.path };
  const fileUrl = (change = {}) => urlWith(urls.siteFiles, { ...base, ...change });
  const parent = data.path.split('/').slice(0, -1).join('/');
  const [fileAction, setFileAction] = useState(null);
  const dismiss = () => setFileAction(null);
  return <>
    <Section title="Browse directories">
      <div className="mmg-max-w-2xl">
        <Field label="Filesystem root">{id => <SelectField id={id} current={data.root}
          items={data.roots.map(root => [root, root === 'web' ? 'Website root' : root === 'expressionengine' ? 'ExpressionEngine installation' : root])}
          onChange={root => window.location.assign(fileUrl({ root, path: '' }))} />}</Field>
      </div>
      {data.listing && <>
        <div className="mmg-flex mmg-flex-wrap mmg-items-center mmg-justify-between mmg-gap-3">
          <div className="mmg-flex mmg-min-w-0 mmg-items-center mmg-gap-2">
            {data.path && <Button asChild variant="ghost"><a href={fileUrl({ path: parent })}><ArrowUp className={iconClass} />Up one level</a></Button>}
            <code className="mmg-break-all mmg-text-xs">{data.root}:/{data.path}</code>
          </div>
          <div className="mmg-flex mmg-gap-2">
            <Button onClick={() => setFileAction('upload')}><Upload className={iconClass} />Upload</Button>
            <ActionMenu label="Create file or folder" actions={[
              { label: 'New folder', onSelect: () => setFileAction('mkdir') },
              { label: 'New text file', onSelect: () => setFileAction('save') },
            ]} />
          </div>
        </div>
        {data.listing.items.length ? <Table columns={[[ 'Name' ], [ 'Type' ], [ 'Size', true ], [ 'Actions', true ]]}>
          {data.listing.items.map(item => <Row key={item.path}>
            <Cell><a className={textLink} href={fileUrl(item.directory ? { path: item.path } : { file: item.path })}>
              {item.directory ? <Folder className={iconClass} /> : <FileText className={iconClass} />}{item.name}
            </a></Cell>
            <Cell>{item.directory ? 'Folder' : 'File'}</Cell>
            <Cell numeric>{item.bytes == null ? '—' : numeric.format(item.bytes) + ' B'}</Cell>
            <Cell numeric>{!item.directory && <Button variant="ghost" asChild>
              <a href={urlWith(urls.download, { root: data.root, file: item.path })} aria-label={'Download ' + item.name}><Download className={iconClass} /></a>
            </Button>}</Cell>
          </Row>)}
        </Table> : <Empty icon={Folder} title="This directory is empty"
          action={<Button onClick={() => setFileAction('save')}>Create a file</Button>} />}
        <Pager previous={data.offset > 0 && fileUrl({ offset: Math.max(0, data.offset - 100) })}
          next={data.listing.next_offset !== null && fileUrl({ offset: data.listing.next_offset })} />
      </>}
    </Section>
    {data.editor && <Section title={data.editor.path}>
      <Form action={fileUrl()} csrf={csrf}>
        <Hidden name="target" value={data.editor.path} />
        <Hidden name="expected" value={data.editor.sha256} />
        <Field label="File contents">{id => <Textarea id={id} name="text" rows={18} spellCheck={false}
          defaultValue={data.editor.text} readOnly={!data.editor.editable} />}</Field>
        {data.editor.editable && <Actions>
          <ActionMenu label="More file actions" actions={[
            { label: 'Copy file', onSelect: () => setFileAction('copy') },
            { label: 'Move or rename', onSelect: () => setFileAction('move') },
          ]} />
          <Button asChild><a href={fileUrl()}>Cancel</a></Button>
          <Button type="submit" variant="primary" name="operation" value="save">Save changes</Button>
        </Actions>}
      </Form>
    </Section>}
    {fileAction && <FileAction mode={fileAction} data={data} action={fileUrl()} csrf={csrf} dismiss={dismiss} />}
  </>;
}

function FileAction({ mode, data, action, csrf, dismiss }) {
  const titles = { upload: 'Upload a text file', mkdir: 'New folder', save: 'New text file', copy: 'Copy file', move: 'Move or rename' };
  const verbs = { upload: 'Upload', mkdir: 'Create folder', save: 'Create file', copy: 'Copy', move: 'Move' };
  const editing = mode === 'copy' || mode === 'move';
  return <Modal title={titles[mode]} description={editing ? 'Choose a path in the current filesystem root.' : 'Choose where the new item belongs.'}
    open={true} onOpenChange={open => { if (!open) dismiss(); }}>
    <Form action={action} csrf={csrf} upload={mode === 'upload'}>
      <Hidden name="operation" value={mode} />
      <Hidden name="expected" value={editing ? data.editor.sha256 : ''} />
      {editing && <Hidden name="source" value={data.editor.path} />}
      {mode === 'upload' ? <>
        <Hidden name="target" value="" />
        <Field label="Text file">{id => <Input id={id} name="upload" type="file" className="mmg-h-auto mmg-py-2" required />}</Field>
      </> : <Field label="Path from this root">{id => <Input id={id} name="target" type="text"
        defaultValue={data.path ? data.path + '/' : ''} required />}</Field>}
      {mode === 'save' && <Field label="File contents">{id => <Textarea id={id} name="text" rows={6} />}</Field>}
      <Actions><Button onClick={dismiss}>Cancel</Button><Button type="submit" variant="primary">{verbs[mode]}</Button></Actions>
    </Form>
  </Modal>;
}

function Updates({ data, urls, csrf }) {
  const { state, ready } = data;
  return <>
    <Section title="Release status" detail={state.checked > 0 ? 'Last checked ' + date.format(state.checked * 1000) + ' UTC' : 'No release check yet'}>
      {!ready && <Notice>Enable PHP cURL, OpenSSL, and ZIP support to check for releases.</Notice>}
      {state.message && <p className="mmg-m-0 mmg-text-sm">{state.message}</p>}
      <Form action={urls.updates} csrf={csrf}>
        <Actions>
          <Button type="submit" name="operation" value="check" disabled={!ready}><CloudDownload className={iconClass} />Check now</Button>
          {ready && state.available && <Button type="submit" name="operation" value="install" variant="primary">Install {state.available}</Button>}
        </Actions>
      </Form>
    </Section>
    <Section title="Automatic updates" detail="Checks run at most daily when you open this screen or the EE scheduled command runs.">
      <Form action={urls.updates} csrf={csrf}>
        <Hidden name="operation" value="configure" />
        <CheckboxField name="automatic" initial={state.automatic}>Install signed compatible releases automatically</CheckboxField>
        <Actions><Button asChild><a href={urls.updates}>Cancel</a></Button><Button type="submit" variant="primary">Save changes</Button></Actions>
      </Form>
    </Section>
    <a className={textLink} href="https://github.com/monstrousmg/eecms-mcp/releases"><GitBranch className={iconClass} />GitHub releases</a>
  </>;
}

const screens = { connections: Connections, media: Media, siteFiles: SiteFiles, updates: Updates };

function App({ page, data, urls, csrf, dark }) {
  useEffect(() => {
    if (data.error) toast.error(data.error);
    if (data.notice || data.message) toast.success(data.notice || data.message);
  }, [data.error, data.notice, data.message]);
  const Screen = screens[page];
  return <div className="mmg-space-y-8 mmg-rounded-lg mmg-bg-white mmg-p-4 mmg-text-left mmg-font-sans mmg-text-sm mmg-text-zinc-950 sm:mmg-p-6 dark:mmg-bg-zinc-950 dark:mmg-text-zinc-50">
    <nav aria-label="MMG MCP settings" className="mmg-flex mmg-flex-wrap mmg-gap-2">
      {sections.map(([id, label, Icon]) => <Button asChild key={id} variant={page === id ? 'primary' : 'ghost'}>
        <a href={urls[id]} aria-current={page === id ? 'page' : undefined}><Icon className="mmg-h-5 mmg-w-5 mmg-shrink-0" />{label}</a>
      </Button>)}
    </nav>
    <Screen data={data} urls={urls} csrf={csrf} />
    <Toaster position="bottom-right" theme={dark ? 'dark' : 'light'} />
  </div>;
}

const target = document.getElementById('mmg-mcp-app');
if (target) {
  const rgb = getComputedStyle(document.body).backgroundColor.match(/\d+(?:\.\d+)*/g);
  const dark = Boolean(rgb && (rgb.length === 3 || Number(rgb[3]) > 0)
    && Number(rgb[0]) * 0.2126 + Number(rgb[1]) * 0.7152 + Number(rgb[2]) * 0.0722 < 128);
  target.classList.toggle('mmg-dark', dark);
  createRoot(target).render(<App {...JSON.parse(target.dataset.settings)} dark={dark} />);
}
