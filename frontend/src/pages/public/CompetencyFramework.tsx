import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import { competencyStandardsApi } from '../../api/competencyStandards'
import { useAuth } from '../../context/AuthContext'

const LEVELS = [
  { name: 'Production', text: 'Growing the crop or raising the animal — nursery, farm management, pest and nutrient management.' },
  { name: 'Post-Harvest', text: 'Handling right after harvest — drying, grading, storage and reducing losses.' },
  { name: 'Processing', text: 'Turning the produce into products — fermentation, copra, meat and food processing.' },
  { name: 'Marketing', text: 'Selling and running it as a business — enterprise planning, Farm Business School, market access.' },
  { name: 'Consumption', text: 'Safe and nutritious use by consumers — food safety, nutrition, inspection.' },
]

const WHERE_APPLIED: Array<{ who: string; where: string; what: string; path?: string }> = [
  { who: 'Trainee', where: 'Dashboard → "Your Competency Gaps"', what: 'Your Table-5 result, a card per commodity with your competency level, the required trainings you have and still need, and a link to join the next batch of a missing one.', path: '/trainee' },
  { who: 'Trainee', where: 'Upcoming Trainings', what: 'Where a gap gets closed — join the next batch of a required training with one tap.', path: '/trainee/upcoming-training' },
  { who: 'Project Officer', where: 'Trainees → a trainee → "Competency Gaps" tab', what: 'The same analysis for any trainee, with the date of the next batch for each missing training.', path: '/officer/trainees' },
  { who: 'Project Officer', where: 'Competency Gaps', what: 'Every trainee at once, filterable by commodity, chain level with a gap, sex and province — to plan follow-up trainings and invite the right people.', path: '/officer/competency-gaps' },
  { who: 'Officer / Admin', where: 'Competency Standards', what: 'Where the standards live: each commodity\'s courses, their chain level, and which are required. Changing them updates every analysis immediately.' },
  { who: 'Officer / Admin', where: 'Training Programs → New / Edit', what: 'Each training is linked to one course of a commodity, which gives it exactly one chain level. Attending it is what counts toward the gap analysis.' },
  { who: 'Officer / Admin', where: 'Dashboard → "Competency Gap Coverage"', what: 'Region-wide: how many trainees completed vs. still lack each chain level (only where their commodities require it), and the share of trainees with no gaps per province.' },
  { who: 'Officer / Admin', where: 'Reports → Competency Gap Report (CSV / PDF)', what: 'Per trainee: commodities and competency level, incomplete chain levels, and the required trainings still missing.' },
  { who: 'Officer', where: 'Trainee record print-out (Activity History PDF)', what: 'The trainee\'s Table-5 result and per-commodity required-training checklist on paper.' },
]

export default function CompetencyFramework() {
  const { user } = useAuth()
  const { data } = useQuery({ queryKey: ['competency-standards'], queryFn: competencyStandardsApi.list })
  const [open, setOpen] = useState<number | null>(null)
  const home = user ? (user.role === 'trainee' ? '/trainee' : user.role === 'admin' ? '/admin' : '/officer') : '/login'

  return (
    <div className="min-h-screen bg-slate-50">
      <header className="border-b border-slate-200 bg-white">
        <div className="mx-auto flex max-w-5xl items-center justify-between gap-3 px-5 py-4">
          <div className="flex items-center gap-3">
            <img src="/logo.png" alt="" className="h-9 w-9 object-contain" />
            <div>
              <p className="text-sm font-semibold text-slate-900">Digital Trainee Tracker</p>
              <p className="text-xs text-slate-500">ATI-RTC XIII · Caraga</p>
            </div>
          </div>
          <Link to={home} className="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
            {user ? '← Back to the system' : 'Sign in'}
          </Link>
        </div>
      </header>

      <main className="mx-auto max-w-5xl space-y-10 px-5 py-10">
        <section>
          <p className="text-xs font-semibold uppercase tracking-[0.2em] text-brand-700">Competency Framework</p>
          <h1 className="mt-2 text-3xl font-semibold text-slate-900">How the Competency Gap Analysis works</h1>
          <p className="mt-3 max-w-3xl text-slate-600">
            The system automatically identifies the <strong>trainings and competencies a trainee has not yet accomplished</strong>, based on
            their <strong>training history</strong> and the <strong>competency standards</strong> stored in the system. It is deterministic and
            uses attendance records only — the same input always gives the same result.
          </p>
        </section>

        <section>
          <h2 className="text-xl font-semibold text-slate-900">1. The agricultural value chain</h2>
          <p className="mt-2 text-slate-600">Every ATI training belongs to exactly one of five chain levels:</p>
          <ol className="mt-4 grid gap-3 sm:grid-cols-5">
            {LEVELS.map((l, i) => (
              <li key={l.name} className="rounded-xl border border-slate-200 bg-white p-4">
                <p className="text-xs font-semibold text-brand-700">{i + 1}</p>
                <p className="font-semibold text-slate-900">{l.name}</p>
                <p className="mt-1 text-xs leading-relaxed text-slate-500">{l.text}</p>
              </li>
            ))}
          </ol>
        </section>

        <section>
          <h2 className="text-xl font-semibold text-slate-900">2. Not every commodity needs all five</h2>
          <p className="mt-2 max-w-3xl text-slate-600">
            ATI trains some commodities only at one level — layer chicken and goat trainings are all <em>Production</em>, while cacao has
            Production and Processing trainings. So each <strong>commodity has its own competency standard</strong>: the list of training
            courses for it, each at one chain level and marked <strong>required</strong> or <strong>optional</strong>. A chain level is
            required for a commodity only if it has at least one required course — the <em>"Required Training"</em> column of the gap table.
            Levels that are not required are shown as <strong>Not Required</strong> and are never counted as gaps.
          </p>
          <div className="mt-4 grid gap-3 md:grid-cols-2">
            <Example
              title="Chicken & Eggs — Production only"
              rows={[['Production', 'Yes'], ['Post-Harvest', 'No'], ['Processing', 'No'], ['Marketing', 'No'], ['Consumption', 'No']]}
            />
            <Example
              title="Cacao — Production and Processing"
              rows={[['Production', 'Yes'], ['Post-Harvest', 'No'], ['Processing', 'Yes'], ['Marketing', 'No'], ['Consumption', 'No']]}
            />
          </div>
        </section>

        <section>
          <h2 className="text-xl font-semibold text-slate-900">3. How a gap is computed</h2>
          <ol className="mt-3 max-w-3xl list-decimal space-y-2 pl-5 text-slate-600">
            <li>Take every training the trainee has <strong>attended</strong> (their Training History Records).</li>
            <li>Each training is a batch of a <strong>course</strong>, which belongs to a <strong>commodity</strong> — this tells which commodities the trainee is working on.</li>
            <li>For each of those commodities, compare its <strong>required courses</strong> with the courses the trainee attended.</li>
            <li>
              Each chain level gets a status: <strong>Complete</strong> (all its required courses attended), <strong>Partially Complete (Gap)</strong>,{' '}
              <strong>Incomplete (Gap)</strong> (none attended), or <strong>Not Required</strong>.
            </li>
            <li>Every required course not yet attended is listed as a <strong>missing training</strong>, with its next scheduled batch if there is one.</li>
            <li>
              The <strong>competency level</strong> for the commodity is the share of its required courses completed:
              <ul className="mt-2 grid gap-2 sm:grid-cols-3">
                {(data?.levels ?? [
                  { name: 'Foundational', rule: 'Less than 50% of the required courses completed' },
                  { name: 'Developmental', rule: '50% to 99% of the required courses completed' },
                  { name: 'Advanced', rule: 'All required courses completed — no gaps' },
                ]).map((l) => (
                  <li key={l.name} className="rounded-lg border border-slate-200 bg-white p-3 text-sm">
                    <p className="font-semibold text-slate-900">{l.name}</p>
                    <p className="text-xs text-slate-500">{l.rule}</p>
                  </li>
                ))}
              </ul>
            </li>
            <li>A trainee with no training linked to a commodity yet is compared against <strong>all five</strong> chain levels (the default).</li>
          </ol>
        </section>

        <section>
          <h2 className="text-xl font-semibold text-slate-900">4. Example — an egg producer</h2>
          <p className="mt-2 max-w-3xl text-slate-600">
            Juan raises layer chickens. Suppose the Chicken &amp; Eggs standard requires two Production courses, and Juan attended one:
          </p>
          <div className="mt-4 overflow-hidden rounded-xl border border-slate-200 bg-white">
            <table className="w-full text-sm">
              <thead className="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr><th className="px-4 py-2">Chicken &amp; Eggs — required training</th><th className="px-4 py-2">Chain level</th><th className="px-4 py-2">Attended</th></tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                <tr><td className="px-4 py-2">Layer Chicken Production and Management</td><td className="px-4 py-2">Production</td><td className="px-4 py-2 text-green-700">✓ Yes</td></tr>
                <tr><td className="px-4 py-2">Free-Range Chicken Production and Management</td><td className="px-4 py-2">Production</td><td className="px-4 py-2 text-red-600">✕ No — gap</td></tr>
              </tbody>
            </table>
          </div>
          <p className="mt-3 max-w-3xl text-slate-600">
            Result: Production is <strong>Partially Complete (Gap)</strong>, the other four levels are <strong>Not Required</strong>, the
            missing training is <em>Free-Range Chicken Production</em>, and Juan is <strong>Developmental</strong> (1 of 2 = 50%) in Chicken &amp;
            Eggs. A rice training would not change this — gaps are counted per commodity.
          </p>
        </section>

        <section>
          <h2 className="text-xl font-semibold text-slate-900">5. Where it is applied in the system</h2>
          <div className="mt-4 overflow-hidden rounded-xl border border-slate-200 bg-white">
            <table className="w-full text-sm">
              <thead className="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr><th className="px-4 py-2">Who</th><th className="px-4 py-2">Where</th><th className="px-4 py-2">What it shows / does</th></tr>
              </thead>
              <tbody className="divide-y divide-slate-100 align-top">
                {WHERE_APPLIED.map((w) => (
                  <tr key={w.where}>
                    <td className="whitespace-nowrap px-4 py-3 font-medium text-slate-700">{w.who}</td>
                    <td className="px-4 py-3 text-slate-800">
                      {w.path && user && w.path.startsWith(home) ? <Link to={w.path} className="font-medium text-brand-700 underline">{w.where}</Link> : w.where}
                    </td>
                    <td className="px-4 py-3 text-slate-600">{w.what}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>

        <section>
          <h2 className="text-xl font-semibold text-slate-900">6. What it does not measure</h2>
          <p className="mt-2 max-w-3xl text-slate-600">
            As set in the study's scope, the analysis is based on <strong>attendance records only</strong>. It does not grade skills, use test
            scores, or make psychological assessments. Pre- and post-tests remain required post-training documents, not competency measures.
          </p>
        </section>

        <section>
          <div className="flex flex-wrap items-baseline justify-between gap-2">
            <h2 className="text-xl font-semibold text-slate-900">7. Competency standards in the system</h2>
            {data && (
              <p className="text-sm text-slate-500">
                {data.data.length} commodities · {data.data.reduce((n, c) => n + c.courses.length, 0)} courses ·{' '}
                {data.data.reduce((n, c) => n + c.courses.filter((x) => x.is_required).length, 0)} required
              </p>
            )}
          </div>
          <p className="mt-2 text-slate-600">Maintained by ATI-RTC XIII Project Officers. Click a commodity to see its courses.</p>
          <div className="mt-4 divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 bg-white">
            {data?.data.map((c) => (
              <div key={c.id}>
                <button
                  type="button"
                  onClick={() => setOpen(open === c.id ? null : c.id)}
                  className="flex w-full flex-wrap items-center justify-between gap-3 px-4 py-3 text-left hover:bg-slate-50"
                  aria-expanded={open === c.id}
                >
                  <span className="font-medium text-slate-900">{open === c.id ? '▾' : '▸'} {c.name}</span>
                  <span className="flex flex-wrap gap-1.5">
                    {LEVELS.map((l) => (
                      <span
                        key={l.name}
                        className={clsx(
                          'rounded-full px-2 py-0.5 text-[11px] font-medium',
                          c.required_chain_levels.includes(l.name as never) ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-400 line-through',
                        )}
                        title={c.required_chain_levels.includes(l.name as never) ? `${l.name}: required` : `${l.name}: not required`}
                      >
                        {l.name}
                      </span>
                    ))}
                  </span>
                </button>
                {open === c.id && (
                  <ul className="space-y-1 bg-slate-50 px-6 py-3 text-sm">
                    {c.courses.map((course) => (
                      <li key={course.id} className="flex flex-wrap justify-between gap-2">
                        <span className="text-slate-700">{course.name}</span>
                        <span className="text-xs text-slate-500">
                          {course.chain_level} · {course.is_required ? <strong className="text-green-700">Required</strong> : 'Optional'} · {course.batches} batch{course.batches === 1 ? '' : 'es'}
                        </span>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            ))}
            {!data && <p className="px-4 py-6 text-sm text-slate-400">Loading standards…</p>}
          </div>
        </section>
      </main>

      <footer className="border-t border-slate-200 bg-white py-6 text-center text-xs text-slate-400">
        Agricultural Training Institute – Regional Training Center XIII, Los Angeles, Butuan City
      </footer>
    </div>
  )
}

function Example({ title, rows }: { title: string; rows: Array<[string, string]> }) {
  return (
    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <p className="border-b border-slate-100 px-4 py-2 text-sm font-semibold text-slate-900">{title}</p>
      <table className="w-full text-sm">
        <thead className="text-left text-xs uppercase tracking-wide text-slate-500">
          <tr><th className="px-4 py-1.5">Chain Level</th><th className="px-4 py-1.5">Required Training</th></tr>
        </thead>
        <tbody>
          {rows.map(([level, req]) => (
            <tr key={level} className={req === 'No' ? 'text-slate-400' : 'text-slate-800'}>
              <td className="px-4 py-1">{level}</td>
              <td className="px-4 py-1">{req}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
