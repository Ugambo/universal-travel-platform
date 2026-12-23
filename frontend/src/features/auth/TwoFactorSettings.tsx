import { useState, type FormEvent } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ShieldCheck } from 'lucide-react'
import { Alert, Badge, Button, Card, Checkbox, Field, Input, Modal, Spinner, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import type { TwoFactorStatus } from '../../lib/types'
import { sessionKey } from './session'

const statusKey = ['two-factor'] as const

interface Setup { secret: string; otpauth_url: string; qr_svg: string }

type Step =
  | { kind: 'idle' }
  | { kind: 'password'; action: 'enable' | 'codes' | 'disable' }
  | { kind: 'scan'; setup: Setup }
  | { kind: 'codes'; codes: string[] }

/** Groups the secret in fours so it can be typed into an app by hand. */
function groupSecret(secret: string) {
  return secret.replace(/(.{4})/g, '$1 ').trim()
}

/**
 * Each person's own two-step sign-in (authenticator app + recovery codes).
 * Used on "My account" and on the setup screen when an agency or the platform requires it.
 */
export function TwoFactorSettings({ required = false, onEnabled }: { required?: boolean; onEnabled?: () => void }) {
  const qc = useQueryClient()
  const toast = useToast()
  const status = useQuery({ queryKey: statusKey, queryFn: () => get<TwoFactorStatus>('/auth/two-factor') })
  const [step, setStep] = useState<Step>({ kind: 'idle' })

  const refresh = async () => {
    await qc.invalidateQueries({ queryKey: statusKey })
    await qc.invalidateQueries({ queryKey: sessionKey })
  }

  if (status.isPending) return <Card title="Two-step sign-in"><Spinner label="Loading" /></Card>
  if (status.isError) return <Card title="Two-step sign-in"><Alert>{toApiError(status.error).message}</Alert></Card>
  const s = status.data

  return (
    <Card title="Two-step sign-in" actions={s.enabled ? <Badge tone="green">On</Badge> : <Badge tone={required ? 'red' : 'gray'}>Off</Badge>}>
      <div className="max-w-2xl space-y-4 text-sm text-slate-600">
        {s.enabled ? (
          <>
            <p className="flex items-start gap-2"><ShieldCheck className="mt-0.5 size-4 shrink-0 text-green-600" aria-hidden />
              Signing in asks for a code from your authenticator app as well as your password{s.confirmed_at ? `, since ${new Date(s.confirmed_at).toLocaleDateString()}` : ''}.</p>
            <p>Recovery codes left: <strong className="text-slate-900">{s.recovery_codes_left}</strong>{s.recovery_codes_left <= 2 && ' — create new ones soon.'}</p>
            <div className="flex flex-wrap gap-2">
              <Button variant="secondary" onClick={() => setStep({ kind: 'password', action: 'codes' })}>New recovery codes</Button>
              <Button variant="secondary" onClick={() => setStep({ kind: 'password', action: 'disable' })}>Turn off</Button>
            </div>
            {required && <p className="text-xs text-slate-500">Your agency or the platform requires two-step sign-in: if you turn it off, you will be asked to set it up again before you can continue.</p>}
          </>
        ) : (
          <>
            <p>Protect your account with a 6-digit code from an authenticator app (for example Google Authenticator, Microsoft Authenticator or 1Password) each time you sign in. Someone who learns your password still cannot sign in without your phone.</p>
            <Button onClick={() => setStep({ kind: 'password', action: 'enable' })}>Turn on two-step sign-in</Button>
          </>
        )}
      </div>

      <PasswordPrompt
        open={step.kind === 'password'}
        action={step.kind === 'password' ? step.action : 'enable'}
        onCancel={() => setStep({ kind: 'idle' })}
        onConfirmed={async (password) => {
          if (step.kind !== 'password') return
          if (step.action === 'enable') {
            setStep({ kind: 'scan', setup: await send<Setup>('post', '/auth/two-factor', { current_password: password }) })
          } else if (step.action === 'codes') {
            const res = await send<{ recovery_codes: string[] }>('post', '/auth/two-factor/recovery-codes', { current_password: password })
            setStep({ kind: 'codes', codes: res.recovery_codes })
            await refresh()
          } else {
            await send('delete', '/auth/two-factor', { current_password: password })
            setStep({ kind: 'idle' })
            toast.success('Two-step sign-in is off')
            await refresh()
          }
        }}
      />

      {step.kind === 'scan' && (
        <ScanAndConfirm setup={step.setup} onCancel={() => { setStep({ kind: 'idle' }); void refresh() }}
          onConfirmed={async (codes) => { setStep({ kind: 'codes', codes }); await qc.invalidateQueries({ queryKey: statusKey }) }} />
      )}

      <RecoveryCodes codes={step.kind === 'codes' ? step.codes : null} onDone={async () => {
        setStep({ kind: 'idle' })
        await refresh()
        onEnabled?.()
      }} />
    </Card>
  )
}

const PROMPTS = {
  enable: { title: 'Turn on two-step sign-in', label: 'Continue' },
  codes: { title: 'Create new recovery codes', label: 'Create new codes' },
  disable: { title: 'Turn off two-step sign-in', label: 'Turn off' },
}

function PasswordPrompt({ open, action, onCancel, onConfirmed }: { open: boolean; action: keyof typeof PROMPTS; onCancel: () => void; onConfirmed: (password: string) => Promise<void> }) {
  const [password, setPassword] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const close = () => { setPassword(''); setError(null); onCancel() }
  const submit = async (e: FormEvent) => {
    e.preventDefault()
    setBusy(true)
    setError(null)
    try {
      await onConfirmed(password)
      setPassword('')
    } catch (err) {
      const apiError = toApiError(err)
      setError(apiError.fieldErrors.current_password?.[0] ?? apiError.message)
    } finally {
      setBusy(false)
    }
  }
  return (
    <Modal open={open} onClose={close} title={PROMPTS[action].title}>
      <form onSubmit={submit} className="space-y-4" noValidate>
        {action === 'codes' && <p className="text-sm text-slate-600">Your current recovery codes stop working.</p>}
        {action === 'disable' && <p className="text-sm text-slate-600">Signing in will only need your password again.</p>}
        <Field label="Your password" error={error ?? undefined} required>
          {(p) => <Input {...p} type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} autoFocus />}
        </Field>
        <div className="flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={close}>Cancel</Button>
          <Button type="submit" loading={busy} variant={action === 'disable' ? 'danger' : 'primary'}>{PROMPTS[action].label}</Button>
        </div>
      </form>
    </Modal>
  )
}

function ScanAndConfirm({ setup, onCancel, onConfirmed }: { setup: Setup; onCancel: () => void; onConfirmed: (codes: string[]) => Promise<void> }) {
  const [code, setCode] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const submit = async (e: FormEvent) => {
    e.preventDefault()
    setBusy(true)
    setError(null)
    try {
      const res = await send<{ recovery_codes: string[] }>('post', '/auth/two-factor/confirm', { code: code.replace(/\s+/g, '') })
      await onConfirmed(res.recovery_codes)
    } catch (err) {
      const apiError = toApiError(err)
      setError(apiError.fieldErrors.code?.[0] ?? apiError.message)
      setCode('')
    } finally {
      setBusy(false)
    }
  }
  return (
    <Modal open onClose={onCancel} title="Scan the code with your app" size="lg">
      <form onSubmit={submit} className="space-y-5" noValidate>
        <ol className="list-decimal space-y-1 pl-5 text-sm text-slate-600">
          <li>Open your authenticator app and add an account (often a <strong>+</strong> button).</li>
          <li>Scan this QR code, or type the key below.</li>
          <li>Enter the 6-digit code the app shows.</li>
        </ol>
        <div className="flex flex-col items-center gap-3 sm:flex-row sm:items-start">
          <img src={`data:image/svg+xml;base64,${btoa(setup.qr_svg)}`} width={192} height={192} alt="QR code for your authenticator app" className="rounded-lg border border-slate-200 bg-surface p-2" />
          <div className="min-w-0 text-sm">
            <p className="font-medium text-slate-700">Key (if you cannot scan)</p>
            <p className="mt-1 break-all rounded bg-slate-100 px-2 py-1 font-mono text-slate-900">{groupSecret(setup.secret)}</p>
            <p className="mt-2 text-xs text-slate-500">Time-based, 6 digits, every 30 seconds.</p>
          </div>
        </div>
        <Field label="Code from the app" error={error ?? undefined} required>
          {(p) => <Input {...p} inputMode="numeric" autoComplete="one-time-code" pattern="[0-9 ]*" maxLength={7} className="max-w-40 tracking-widest" value={code} onChange={(e) => setCode(e.target.value)} autoFocus />}
        </Field>
        <div className="flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={onCancel}>Cancel</Button>
          <Button type="submit" loading={busy}>Turn on</Button>
        </div>
      </form>
    </Modal>
  )
}

function RecoveryCodes({ codes, onDone }: { codes: string[] | null; onDone: () => void }) {
  const toast = useToast()
  const [saved, setSaved] = useState(false)
  const text = (codes ?? []).join('\n')
  const download = () => {
    const url = URL.createObjectURL(new Blob([`Recovery codes for two-step sign-in. Each works once.\n\n${text}\n`], { type: 'text/plain' }))
    const a = Object.assign(document.createElement('a'), { href: url, download: 'recovery-codes.txt' })
    a.click()
    URL.revokeObjectURL(url)
  }
  return (
    <Modal open={!!codes} onClose={() => { if (saved) { setSaved(false); onDone() } }} title="Save your recovery codes">
      <div className="space-y-4">
        <Alert tone="warning">If you lose your phone, a recovery code is the only way to sign in without help. Each code works once. They are shown only now.</Alert>
        <ul className="grid grid-cols-2 gap-2 rounded-lg bg-slate-50 p-4 font-mono text-sm text-slate-900">
          {(codes ?? []).map((c) => <li key={c}>{c}</li>)}
        </ul>
        <div className="flex flex-wrap gap-2">
          <Button variant="secondary" onClick={() => navigator.clipboard?.writeText(text).then(() => toast.success('Copied'), () => toast.error('Copy failed'))}>Copy</Button>
          <Button variant="secondary" onClick={download}>Download .txt</Button>
        </div>
        <Checkbox label="I have saved these codes somewhere safe" checked={saved} onChange={(e) => setSaved(e.target.checked)} />
        <div className="flex justify-end">
          <Button disabled={!saved} onClick={() => { setSaved(false); onDone() }}>Done</Button>
        </div>
      </div>
    </Modal>
  )
}
