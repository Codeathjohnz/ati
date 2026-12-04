import { useEffect, useMemo, useState, type FormEvent } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { useMutation, useQuery } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import { joinApi, type JoinProgramSummary, type JoinSignupPayload } from '../../api/join'
import { extractErrorMessage } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import { Button, ErrorBlock, Field, Input, LoadingBlock, PasswordInput, Select } from '../../components/ui'
import { isIos, isRunningAsApp, useInstallPrompt } from '../../pwa'

/** Remembered so an install mid-flow (the installed app opens at "/") can resume here. */
export const PENDING_JOIN_KEY = 'dtt.pendingJoinToken'

type Step = 'choose' | 'account' | 'done'

const EMPTY_FORM: Omit<JoinSignupPayload, 'token'> = {
  first_name: '', middle_name: '', last_name: '', suffix: '', sex: '', birthdate: '',
  contact_number: '', email: '', barangay: '', city_municipality: '', province: '', region: '',
  lgu_income_class: '', educational_level: '', occupation: '', organization_affiliation: '',
  username: '', password: '', password_confirmation: '',
}

export default function JoinTraining() {
  const [searchParams] = useSearchParams()
  const token = searchParams.get('token') ?? ''
  const { user, isAuthenticated, isLoading: authLoading } = useAuth()
  const [step, setStep] = useState<Step>(() => (isRunningAsApp() ? 'account' : 'choose'))
  const [joined, setJoined] = useState<{ program: JoinProgramSummary; already: boolean; newAccount: boolean } | null>(null)

  const preview = useQuery({
    queryKey: ['join', token],
    queryFn: () => joinApi.preview(token),
    enabled: token !== '',
    retry: false,
  })

  useEffect(() => {
    if (token) localStorage.setItem(PENDING_JOIN_KEY, token)
  }, [token])

  // An expired / invalid invitation must not keep pulling the app back here.
  useEffect(() => {
    if (preview.error && localStorage.getItem(PENDING_JOIN_KEY) === token) localStorage.removeItem(PENDING_JOIN_KEY)
  }, [preview.error, token])

  const finish = (program: JoinProgramSummary, already: boolean, newAccount: boolean) => {
    localStorage.removeItem(PENDING_JOIN_KEY)
    setJoined({ program, already, newAccount })
    setStep('done')
  }

  const program = preview.data?.training_program

  return (
    <div className="min-h-screen bg-slate-50 px-4 py-8">
      <div className="mx-auto w-full max-w-md space-y-4">
        <header className="text-center">
          <img src="/logo.png" alt="ATI logo" className="mx-auto h-14 w-14 object-contain" />
          <p className="mt-2 text-xs font-semibold uppercase tracking-[0.2em] text-brand-700">Digital Trainee Tracker</p>
          <h1 className="mt-1 text-xl font-semibold text-slate-900">Training Registration</h1>
        </header>

        {!token && <Panel><ErrorBlock message="This link is missing its registration code. Please scan the QR code again." /></Panel>}
        {token && preview.isLoading && <Panel><LoadingBlock label="Opening invitation…" /></Panel>}
        {token && preview.error && (
          <Panel>
            <ErrorBlock message={extractErrorMessage(preview.error, 'This registration link is invalid or has expired.')} />
          </Panel>
        )}

        {program && <ProgramCard program={program} />}

        {program && step === 'choose' && <ChooseHowToContinue onBrowser={() => setStep('account')} />}

        {program && step === 'account' && (
          <>
            {authLoading && <Panel><LoadingBlock label="Checking your session…" /></Panel>}
            {!authLoading && isAuthenticated && user?.role === 'trainee' && (
              <JoinAsExistingTrainee token={token} name={user.name} onJoined={(p, already) => finish(p, already, false)} />
            )}
            {!authLoading && isAuthenticated && user?.role !== 'trainee' && (
              <Panel>
                <p className="text-sm text-slate-600">
                  You're signed in as <strong>{user?.name}</strong> ({user?.role.replace('_', ' ')}). Only trainee accounts can
                  register through this link — sign out first, or open it on the trainee's phone.
                </p>
              </Panel>
            )}
            {!authLoading && !isAuthenticated && (
              <SignupForm
                token={token}
                educationalLevels={preview.data?.educational_levels ?? []}
                onRegistered={(p) => finish(p, false, true)}
              />
            )}
          </>
        )}

        {step === 'done' && joined && <Success {...joined} />}
      </div>
    </div>
  )
}

function Panel({ children }: { children: React.ReactNode }) {
  return <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">{children}</div>
}

function formatRange(start: string | null, end: string | null) {
  if (!start) return null
  const fmt = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString(undefined, { month: 'long', day: 'numeric', year: 'numeric' })
  return end && end !== start ? `${fmt(start)} – ${fmt(end)}` : fmt(start)
}

function ProgramCard({ program }: { program: JoinProgramSummary }) {
  const dates = formatRange(program.start_date, program.end_date)
  return (
    <Panel>
      {program.poster_url && (
        <img src={program.poster_url} alt={`Poster for ${program.name}`} className="-mx-5 -mt-5 mb-4 block w-[calc(100%+2.5rem)] max-w-none rounded-t-2xl" />
      )}
      <p className="text-xs font-medium uppercase tracking-wide text-slate-400">You're invited to</p>
      <h2 className="mt-1 text-base font-semibold leading-snug text-slate-900">{program.name}</h2>
      <dl className="mt-3 space-y-1 text-sm text-slate-600">
        {dates && <div className="flex gap-2"><dt className="w-14 shrink-0 text-slate-400">When</dt><dd>{dates}</dd></div>}
        {program.venue && <div className="flex gap-2"><dt className="w-14 shrink-0 text-slate-400">Where</dt><dd>{program.venue}</dd></div>}
        {program.chain_levels && program.chain_levels.length > 0 && (
          <div className="flex gap-2"><dt className="w-14 shrink-0 text-slate-400">Focus</dt><dd>{program.chain_levels.join(', ')}</dd></div>
        )}
      </dl>
    </Panel>
  )
}

function ChooseHowToContinue({ onBrowser }: { onBrowser: () => void }) {
  const { canPrompt, promptInstall } = useInstallPrompt()
  const [showIosSteps, setShowIosSteps] = useState(false)
  const [showOtherSteps, setShowOtherSteps] = useState(false)
  const ios = isIos()

  const install = async () => {
    if (canPrompt) {
      await promptInstall()
      return
    }
    if (ios) setShowIosSteps(true)
    else setShowOtherSteps(true)
  }

  return (
    <Panel>
      <h3 className="text-sm font-semibold text-slate-900">How do you want to continue?</h3>
      <p className="mt-1 text-sm text-slate-500">Either way you'll create your account and be registered for this training.</p>

      <div className="mt-4 space-y-3">
        <button
          type="button"
          onClick={install}
          className="flex w-full items-center gap-3 rounded-xl border-2 border-brand-600 bg-brand-50 p-4 text-left transition hover:bg-brand-100"
        >
          <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-600 text-lg text-white">⬇</span>
          <span>
            <span className="block text-sm font-semibold text-slate-900">Download the app</span>
            <span className="block text-xs text-slate-600">Adds "ATI Trainee" to your home screen — free, no app store needed.</span>
          </span>
        </button>

        <button
          type="button"
          onClick={onBrowser}
          className="flex w-full items-center gap-3 rounded-xl border border-slate-300 bg-white p-4 text-left transition hover:bg-slate-50"
        >
          <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-lg">🌐</span>
          <span>
            <span className="block text-sm font-semibold text-slate-900">Continue in browser</span>
            <span className="block text-xs text-slate-600">Register right here without installing anything.</span>
          </span>
        </button>
      </div>

      {showIosSteps && (
        <InstallSteps
          steps={[
            <>Tap the <strong>Share</strong> button <span aria-hidden>⎋</span> at the bottom of Safari.</>,
            <>Scroll and tap <strong>Add to Home Screen</strong>.</>,
            <>Tap <strong>Add</strong>, then open <strong>ATI Trainee</strong> from your home screen to finish registering.</>,
          ]}
          onBrowser={onBrowser}
        />
      )}
      {showOtherSteps && (
        <InstallSteps
          steps={[
            <>Open your browser menu (<strong>⋮</strong> at the top right).</>,
            <>Tap <strong>Install app</strong> or <strong>Add to Home screen</strong>.</>,
            <>Open <strong>ATI Trainee</strong> from your home screen to finish registering.</>,
          ]}
          onBrowser={onBrowser}
        />
      )}
    </Panel>
  )
}

function InstallSteps({ steps, onBrowser }: { steps: React.ReactNode[]; onBrowser: () => void }) {
  return (
    <div className="mt-4 rounded-xl bg-slate-50 p-4">
      <ol className="list-decimal space-y-1.5 pl-5 text-sm text-slate-700">
        {steps.map((s, i) => <li key={i}>{s}</li>)}
      </ol>
      <p className="mt-3 text-xs text-slate-500">
        Your invitation is saved — the app will bring you back to it.{' '}
        <button type="button" onClick={onBrowser} className="font-medium text-brand-700 underline">Or continue in browser</button>
      </p>
    </div>
  )
}

function JoinAsExistingTrainee({ token, name, onJoined }: { token: string; name: string; onJoined: (p: JoinProgramSummary, already: boolean) => void }) {
  const join = useMutation({
    mutationFn: () => joinApi.joinExisting(token),
    onSuccess: (res) => onJoined(res.training_program, res.already_registered),
  })

  return (
    <Panel>
      <p className="text-sm text-slate-600">Signed in as <strong>{name}</strong>.</p>
      {join.error && <div className="mt-3"><ErrorBlock message={extractErrorMessage(join.error)} /></div>}
      <Button className="mt-4 w-full" onClick={() => join.mutate()} disabled={join.isPending}>
        {join.isPending ? 'Registering…' : 'Register me for this training'}
      </Button>
    </Panel>
  )
}

function SignupForm({ token, educationalLevels, onRegistered }: { token: string; educationalLevels: string[]; onRegistered: (p: JoinProgramSummary) => void }) {
  const { startSession } = useAuth()
  const [form, setForm] = useState(EMPTY_FORM)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [formError, setFormError] = useState<string | null>(null)
  const set = (key: keyof typeof EMPTY_FORM, value: string) => setForm((f) => ({ ...f, [key]: value }))

  const locations = useQuery({ queryKey: ['join', 'locations'], queryFn: joinApi.locations, staleTime: Infinity })
  const provinces = useMemo(() => [...new Set((locations.data ?? []).map((l) => l.province))].sort(), [locations.data])
  const cities = useMemo(
    () => (locations.data ?? []).filter((l) => l.province === form.province).sort((a, b) => a.city_municipality.localeCompare(b.city_municipality)),
    [locations.data, form.province],
  )

  const pickCity = (name: string) => {
    const loc = cities.find((c) => c.city_municipality === name)
    setForm((f) => ({ ...f, city_municipality: name, barangay: '', region: loc?.region ?? '', lgu_income_class: loc?.lgu_income_class ?? '' }))
  }

  const cityId = cities.find((c) => c.city_municipality === form.city_municipality)?.id
  const barangays = useQuery({
    queryKey: ['join', 'barangays', cityId],
    queryFn: () => joinApi.barangays(cityId!),
    enabled: cityId !== undefined,
    staleTime: Infinity,
  })

  const today = new Date().toISOString().slice(0, 10)

  const register = useMutation({
    mutationFn: () => {
      const payload = Object.fromEntries(Object.entries({ ...form, token }).filter(([, v]) => v !== '')) as unknown as JoinSignupPayload
      return joinApi.register(payload)
    },
    onSuccess: (res) => {
      startSession(res.token, res.user)
      onRegistered(res.training_program)
    },
    onError: (err) => {
      if (isAxiosError(err) && err.response?.status === 422 && err.response.data?.errors) {
        const fieldErrors = Object.fromEntries(
          Object.entries(err.response.data.errors as Record<string, string[]>).map(([k, v]) => [k, v[0]]),
        )
        setErrors(fieldErrors)
        setFormError('Please fix the highlighted fields.')
      } else {
        setErrors({})
        setFormError(extractErrorMessage(err, 'Could not create your account.'))
      }
    },
  })

  const submit = (e: FormEvent) => {
    e.preventDefault()
    setFormError(null)
    if (form.password !== form.password_confirmation) {
      setErrors({ password_confirmation: 'Passwords do not match.' })
      return
    }
    setErrors({})
    register.mutate()
  }

  const next = `/join?token=${encodeURIComponent(token)}`

  return (
    <form onSubmit={submit} className="space-y-4">
      <Panel>
        <div className="flex items-baseline justify-between gap-2">
          <h3 className="text-sm font-semibold text-slate-900">Create your trainee account</h3>
          <Link to={`/login?next=${encodeURIComponent(next)}`} className="shrink-0 text-xs font-medium text-brand-700 underline">
            I already have one
          </Link>
        </div>

        <Section title="Your name">
          <Field label="First name *" error={errors.first_name}><Input value={form.first_name} onChange={(e) => set('first_name', e.target.value)} required autoComplete="given-name" /></Field>
          <Field label="Middle name" error={errors.middle_name}><Input value={form.middle_name} onChange={(e) => set('middle_name', e.target.value)} autoComplete="additional-name" /></Field>
          <div className="grid grid-cols-[1fr_6rem] gap-3">
            <Field label="Last name *" error={errors.last_name}><Input value={form.last_name} onChange={(e) => set('last_name', e.target.value)} required autoComplete="family-name" /></Field>
            <Field label="Suffix" error={errors.suffix}><Input value={form.suffix} onChange={(e) => set('suffix', e.target.value)} placeholder="Jr." /></Field>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <Field label="Sex *" error={errors.sex}>
              <Select value={form.sex} onChange={(e) => set('sex', e.target.value)} required>
                <option value="">Select…</option>
                <option value="Female">Female</option>
                <option value="Male">Male</option>
              </Select>
            </Field>
            <Field label="Birthdate" error={errors.birthdate}><Input type="date" value={form.birthdate} max={today} onChange={(e) => set('birthdate', e.target.value)} /></Field>
          </div>
        </Section>

        <Section title="Contact & address">
          <Field label="Mobile number" error={errors.contact_number}><Input type="tel" inputMode="tel" value={form.contact_number} onChange={(e) => set('contact_number', e.target.value)} placeholder="09XX XXX XXXX" autoComplete="tel" /></Field>
          <Field label="Email *" error={errors.email}><Input type="email" value={form.email} onChange={(e) => set('email', e.target.value)} required autoComplete="email" placeholder="you@example.com" /></Field>
          <p className="-mt-2 text-xs text-slate-500">We'll send a reset link here if you ever forget your password.</p>
          <Field label="Province *" error={errors.province}>
            <Select value={form.province} onChange={(e) => setForm((f) => ({ ...f, province: e.target.value, city_municipality: '', barangay: '', region: '', lgu_income_class: '' }))} required>
              <option value="">{locations.isLoading ? 'Loading…' : 'Select province…'}</option>
              {provinces.map((p) => <option key={p} value={p}>{p}</option>)}
            </Select>
          </Field>
          <Field label="City / Municipality *" error={errors.city_municipality}>
            <Select value={form.city_municipality} onChange={(e) => pickCity(e.target.value)} required disabled={!form.province}>
              <option value="">{form.province ? 'Select city / municipality…' : 'Choose a province first'}</option>
              {cities.map((c) => <option key={c.id} value={c.city_municipality}>{c.city_municipality}</option>)}
            </Select>
          </Field>
          <Field label="Barangay *" error={errors.barangay}>
            <Select value={form.barangay} onChange={(e) => set('barangay', e.target.value)} required disabled={!cityId}>
              <option value="">
                {!cityId ? 'Choose a city / municipality first' : barangays.isLoading ? 'Loading…' : 'Select barangay…'}
              </option>
              {(barangays.data ?? []).map((b) => <option key={b} value={b}>{b}</option>)}
            </Select>
          </Field>
        </Section>

        <Section title="Background (optional)">
          <Field label="Highest education" error={errors.educational_level}>
            <Select value={form.educational_level} onChange={(e) => set('educational_level', e.target.value)}>
              <option value="">Select…</option>
              {educationalLevels.map((l) => <option key={l} value={l}>{l}</option>)}
            </Select>
          </Field>
          <Field label="Occupation" error={errors.occupation}><Input value={form.occupation} onChange={(e) => set('occupation', e.target.value)} placeholder="e.g. Farmer" /></Field>
          <Field label="Organization / Association" error={errors.organization_affiliation}><Input value={form.organization_affiliation} onChange={(e) => set('organization_affiliation', e.target.value)} /></Field>
        </Section>

        <Section title="Sign-in details">
          <Field label="Username *" error={errors.username}><Input value={form.username} onChange={(e) => set('username', e.target.value.trim())} required minLength={4} autoCapitalize="none" autoComplete="username" placeholder="e.g. juan.delacruz" /></Field>
          <Field label="Password *" error={errors.password}><PasswordInput value={form.password} onChange={(e) => set('password', e.target.value)} required minLength={8} autoComplete="new-password" /></Field>
          <Field label="Confirm password *" error={errors.password_confirmation}><PasswordInput value={form.password_confirmation} onChange={(e) => set('password_confirmation', e.target.value)} required minLength={8} autoComplete="new-password" /></Field>
          <p className="text-xs text-slate-500">At least 8 characters. You'll use this to sign in next time.</p>
        </Section>
      </Panel>

      {formError && <ErrorBlock message={formError} />}
      {errors.token && <ErrorBlock message={errors.token} />}

      <Button type="submit" className="w-full py-3 text-base" disabled={register.isPending}>
        {register.isPending ? 'Creating your account…' : 'Create account & register'}
      </Button>
    </form>
  )
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <fieldset className="mt-5 space-y-3 border-t border-slate-100 pt-4 first-of-type:mt-4">
      <legend className="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-400">{title}</legend>
      {children}
    </fieldset>
  )
}

function Success({ program, already, newAccount }: { program: JoinProgramSummary; already: boolean; newAccount: boolean }) {
  const navigate = useNavigate()
  const { canPrompt, promptInstall } = useInstallPrompt()
  const showInstall = !isRunningAsApp()

  return (
    <Panel>
      <div className="text-center">
        <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-green-100 text-2xl text-green-700">✓</div>
        <p className="mt-3 text-base font-semibold text-green-700">
          {already ? "You're already registered!" : "You're registered!"}
        </p>
        <p className="mt-1 text-sm text-slate-600">
          {newAccount ? 'Your account was created and you' : 'You'} are on the list for <strong>{program.name}</strong>.
        </p>
      </div>
      <Button className="mt-5 w-full" onClick={() => navigate('/trainee', { replace: true })}>Go to my dashboard</Button>
      {showInstall && canPrompt && (
        <Button variant="secondary" className="mt-2 w-full" onClick={() => void promptInstall()}>⬇ Install the app for next time</Button>
      )}
      {showInstall && !canPrompt && isIos() && (
        <p className="mt-3 text-center text-xs text-slate-500">Tip: tap Share → <strong>Add to Home Screen</strong> to keep the app handy.</p>
      )}
    </Panel>
  )
}
