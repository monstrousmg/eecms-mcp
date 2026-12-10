import React, { useId, useState } from 'react';
import * as Checkbox from '@radix-ui/react-checkbox';
import * as Dialog from '@radix-ui/react-dialog';
import * as Dropdown from '@radix-ui/react-dropdown-menu';
import * as Label from '@radix-ui/react-label';
import * as Select from '@radix-ui/react-select';
import { Slot } from '@radix-ui/react-slot';
import { AlertCircle, Check, ChevronDown, ChevronLeft, ChevronRight, MoreHorizontal, X } from 'lucide-react';

export const iconClass = 'mmg-h-4 mmg-w-4 mmg-shrink-0';
export const control = 'mmg-box-border mmg-w-full mmg-rounded-md mmg-border mmg-border-solid mmg-border-zinc-300 mmg-bg-white mmg-px-3 mmg-text-sm mmg-text-zinc-950 focus:mmg-outline-none focus:mmg-ring-2 focus:mmg-ring-zinc-500 dark:mmg-border-zinc-700 dark:mmg-bg-zinc-900 dark:mmg-text-zinc-50';
const popup = 'mmg-z-50 mmg-rounded-md mmg-border mmg-border-solid mmg-border-zinc-200 mmg-bg-white mmg-p-1 mmg-text-sm mmg-text-zinc-900 dark:mmg-border-zinc-700 dark:mmg-bg-zinc-900 dark:mmg-text-zinc-50';
const option = 'mmg-flex mmg-cursor-default mmg-items-center mmg-gap-2 mmg-rounded-md mmg-px-3 mmg-py-2 focus:mmg-outline-none data-[highlighted]:mmg-bg-zinc-100 dark:data-[highlighted]:mmg-bg-zinc-800';

export function buttonClass(variant) {
  const base = 'mmg-inline-flex mmg-min-h-9 mmg-items-center mmg-justify-center mmg-gap-2 mmg-whitespace-nowrap mmg-rounded-md mmg-px-3 mmg-py-2 mmg-text-sm mmg-font-medium mmg-no-underline mmg-transition-colors focus-visible:mmg-outline-none focus-visible:mmg-ring-2 focus-visible:mmg-ring-zinc-500 disabled:mmg-pointer-events-none disabled:mmg-opacity-50';
  const variants = {
    primary: 'mmg-border-0 mmg-bg-zinc-950 mmg-text-white hover:mmg-bg-zinc-800 dark:mmg-bg-zinc-100 dark:mmg-text-zinc-950 dark:hover:mmg-bg-white',
    outline: 'mmg-border mmg-border-solid mmg-border-zinc-200 mmg-bg-white mmg-text-zinc-800 hover:mmg-bg-zinc-100 dark:mmg-border-zinc-700 dark:mmg-bg-zinc-900 dark:mmg-text-zinc-100 dark:hover:mmg-bg-zinc-800',
    ghost: 'mmg-border-0 mmg-bg-transparent mmg-text-zinc-700 hover:mmg-bg-zinc-100 dark:mmg-text-zinc-200 dark:hover:mmg-bg-zinc-800',
    danger: 'mmg-border-0 mmg-bg-red-700 mmg-text-white hover:mmg-bg-red-800',
  };
  return base + ' ' + variants[variant ?? 'outline'];
}

export function Button({ asChild = false, variant, className = '', ...props }) {
  const Component = asChild ? Slot : 'button';
  return <Component {...(!asChild && { type: 'button' })} {...props} className={buttonClass(variant) + ' ' + className} />;
}

export function Field({ label, children, hint }) {
  const id = useId();
  const description = hint ? id + '-hint' : undefined;
  return <div className="mmg-min-w-0">
    <Label.Root htmlFor={id} className="mmg-mb-1.5 mmg-block mmg-text-sm mmg-font-medium">{label}</Label.Root>
    {children(id, description)}
    {hint && <div id={description} className="mmg-mt-1.5 mmg-text-xs mmg-text-zinc-600 dark:mmg-text-zinc-400">{hint}</div>}
  </div>;
}

export function Input({ className = '', ...props }) {
  return <input {...props} className={control + ' mmg-h-9 ' + className} />;
}

export function Textarea(props) {
  return <textarea {...props} className={control + ' mmg-block mmg-resize-y mmg-py-2 mmg-font-mono mmg-leading-relaxed'} />;
}

function portal() { return document.getElementById('mmg-mcp-app'); }

export function SelectField({ name, id, describedBy, current, items, onChange }) {
  return <Select.Root name={name} defaultValue={current} onValueChange={onChange}>
    <Select.Trigger id={id} aria-describedby={describedBy} className={control + ' mmg-flex mmg-h-9 mmg-items-center mmg-justify-between mmg-gap-2 mmg-text-left'}>
      <Select.Value />
      <Select.Icon asChild><ChevronDown className={iconClass} /></Select.Icon>
    </Select.Trigger>
    <Select.Portal container={portal()}>
      <Select.Content position="popper" sideOffset={4} className={popup + ' mmg-min-w-48'}>
        <Select.Viewport>
          {items.map(([value, label]) => <Select.Item key={value} value={value} className={option}>
            <Select.ItemIndicator><Check className={iconClass} /></Select.ItemIndicator>
            <Select.ItemText>{label}</Select.ItemText>
          </Select.Item>)}
        </Select.Viewport>
      </Select.Content>
    </Select.Portal>
  </Select.Root>;
}

export function CheckboxField({ initial, name, children }) {
  const id = useId();
  return <div className="mmg-flex mmg-items-center mmg-gap-3">
    <Checkbox.Root id={id} name={name} value="y" defaultChecked={initial}
      className="mmg-flex mmg-h-4 mmg-w-4 mmg-items-center mmg-justify-center mmg-rounded-sm mmg-border mmg-border-solid mmg-border-zinc-400 mmg-bg-white mmg-p-0 mmg-text-zinc-900 focus-visible:mmg-outline-none focus-visible:mmg-ring-2 focus-visible:mmg-ring-zinc-500 dark:mmg-bg-zinc-900 dark:mmg-text-zinc-50">
      <Checkbox.Indicator><Check className={iconClass} /></Checkbox.Indicator>
    </Checkbox.Root>
    <Label.Root htmlFor={id} className="mmg-text-sm mmg-font-medium">{children}</Label.Root>
  </div>;
}

export function ActionMenu({ label, actions }) {
  return <Dropdown.Root>
    <Dropdown.Trigger asChild><Button variant="ghost" aria-label={label}><MoreHorizontal className={iconClass} /></Button></Dropdown.Trigger>
    <Dropdown.Portal container={portal()}>
      <Dropdown.Content align="end" sideOffset={4} className={popup + ' mmg-min-w-36'}>
        {actions.map(({ label: action, onSelect }) => <Dropdown.Item key={action} onSelect={onSelect} className={option}>{action}</Dropdown.Item>)}
      </Dropdown.Content>
    </Dropdown.Portal>
  </Dropdown.Root>;
}

export function Modal({ title, description, open, onOpenChange, children }) {
  return <Dialog.Root open={open} onOpenChange={onOpenChange}>
    <Dialog.Portal container={portal()}>
      <Dialog.Overlay className="mmg-fixed mmg-inset-0 mmg-z-40 mmg-bg-zinc-950/35" />
      <Dialog.Content className="mmg-fixed mmg-inset-x-4 mmg-top-1/4 mmg-z-50 mmg-mx-auto mmg-max-h-96 mmg-max-w-lg mmg-overflow-auto mmg-rounded-lg mmg-border mmg-border-solid mmg-border-zinc-200 mmg-bg-white mmg-p-6 mmg-text-left mmg-text-zinc-950 dark:mmg-border-zinc-700 dark:mmg-bg-zinc-900 dark:mmg-text-zinc-50">
        <header className="mmg-mb-6 mmg-flex mmg-items-start mmg-justify-between mmg-gap-4">
          <div>
            <Dialog.Title className="mmg-m-0 mmg-text-lg mmg-font-semibold">{title}</Dialog.Title>
            <Dialog.Description className="mmg-mb-0 mmg-mt-1 mmg-text-sm mmg-text-zinc-600 dark:mmg-text-zinc-400">{description}</Dialog.Description>
          </div>
          <Dialog.Close asChild><Button variant="ghost" aria-label="Close"><X className={iconClass} /></Button></Dialog.Close>
        </header>
        {children}
      </Dialog.Content>
    </Dialog.Portal>
  </Dialog.Root>;
}

export function Form({ csrf, children, action, upload = false, ...props }) {
  const [pending, setPending] = useState(false);
  return <form {...props} action={action} method="post" encType={upload ? 'multipart/form-data' : undefined}
    onSubmit={() => setPending(true)} aria-busy={pending} className="mmg-relative mmg-m-0 mmg-max-w-2xl mmg-space-y-4">
    <input type="hidden" name="csrf_token" value={csrf} />
    {children}
    {pending && <div aria-hidden="true" className="mmg-pointer-events-none mmg-absolute mmg-inset-0 mmg-flex mmg-flex-col mmg-justify-center mmg-gap-3 mmg-bg-white/90 dark:mmg-bg-zinc-900/90">
      <div className="mmg-h-9 mmg-w-full mmg-animate-pulse mmg-rounded-md mmg-bg-zinc-200 dark:mmg-bg-zinc-800"></div>
      <div className="mmg-h-9 mmg-w-32 mmg-animate-pulse mmg-rounded-md mmg-bg-zinc-200 dark:mmg-bg-zinc-800"></div>
    </div>}
  </form>;
}

export function Actions({ children }) {
  return <div className="mmg-flex mmg-flex-wrap mmg-justify-end mmg-gap-2">{children}</div>;
}

export function Section({ title, detail, children, id }) {
  const fallback = useId();
  const heading = id || fallback;
  return <section aria-labelledby={heading} className="mmg-space-y-4">
    <header>
      <h2 id={heading} className="mmg-m-0 mmg-text-base mmg-font-semibold mmg-tracking-tight">{title}</h2>
      {detail && <p className="mmg-mb-0 mmg-mt-1 mmg-text-sm mmg-text-zinc-600 dark:mmg-text-zinc-400">{detail}</p>}
    </header>
    {children}
  </section>;
}

export function Empty({ icon: Icon, title, detail, action }) {
  return <div className="mmg-flex mmg-items-start mmg-gap-3 mmg-rounded-md mmg-border mmg-border-solid mmg-border-zinc-200 mmg-bg-zinc-50 mmg-p-4 dark:mmg-border-zinc-800 dark:mmg-bg-zinc-950">
    <Icon className="mmg-mt-0.5 mmg-h-5 mmg-w-5 mmg-shrink-0 mmg-text-zinc-500" aria-hidden="true" />
    <div className="mmg-space-y-2">
      <div className="mmg-font-medium">{title}</div>
      {detail && <div className="mmg-text-sm mmg-text-zinc-600 dark:mmg-text-zinc-400">{detail}</div>}
      {action}
    </div>
  </div>;
}

export function Notice({ children }) {
  return <div className="mmg-flex mmg-gap-2 mmg-rounded-md mmg-border mmg-border-solid mmg-border-amber-200 mmg-bg-amber-50 mmg-p-3 mmg-text-sm mmg-text-amber-950 dark:mmg-border-amber-900 dark:mmg-bg-amber-950 dark:mmg-text-amber-100">
    <AlertCircle className={iconClass} />{children}
  </div>;
}

export function Table({ columns, children }) {
  return <div className="mmg-overflow-x-auto mmg-rounded-md mmg-border mmg-border-solid mmg-border-zinc-200 dark:mmg-border-zinc-800">
    <table className="mmg-w-full mmg-border-collapse mmg-bg-white mmg-text-left mmg-text-sm mmg-shadow-none dark:mmg-bg-zinc-950">
      <thead className="mmg-bg-zinc-50 mmg-text-xs mmg-font-medium mmg-text-zinc-600 dark:mmg-bg-zinc-900 dark:mmg-text-zinc-300"><tr>
        {columns.map(([name, numeric]) => <th key={name} scope="col" className={'mmg-px-4 mmg-py-3 ' + (numeric ? 'mmg-text-right' : 'mmg-text-left')}>{name}</th>)}
      </tr></thead>
      <tbody>{children}</tbody>
    </table>
  </div>;
}

export function Row({ children }) {
  return <tr className="mmg-border-0 mmg-border-t mmg-border-solid mmg-border-zinc-100 hover:mmg-bg-zinc-50 dark:mmg-border-zinc-800 dark:hover:mmg-bg-zinc-900">{children}</tr>;
}

export function Cell({ numeric, children }) {
  return <td className={'mmg-px-4 mmg-py-3 mmg-align-middle ' + (numeric ? 'mmg-text-right mmg-tabular-nums' : 'mmg-text-left')}>{children}</td>;
}

export function Pager({ previous, next }) {
  if (!previous && !next) return null;
  return <nav aria-label="Pagination" className="mmg-flex mmg-justify-end mmg-gap-2">
    {previous && <Button asChild variant="ghost"><a href={previous}><ChevronLeft className={iconClass} />Previous</a></Button>}
    {next && <Button asChild variant="ghost"><a href={next}>Next<ChevronRight className={iconClass} /></a></Button>}
  </nav>;
}
