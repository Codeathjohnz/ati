import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import clsx from 'clsx'
import { traineeTestApi, type TestReviewItem } from '../../api/tests'
import { extractErrorMessage } from '../../api/client'
import { Button, Card, ErrorBlock, Field, Input, LoadingBlock, Modal } from '../../components/ui'
import type { TestType } from '../../types'

/**
 * Take a pre-/post-test once, then review it: every question with the
 * trainee's answer, the correct answer, and whether it was right.
 */
export default function TakeTest() {
  const { trainingHistoryId, type } = useParams<{ trainingHistoryId: string; type: TestType }>()
  const historyId = Number(trainingHistoryId)
  const queryClient = useQueryClient()

  const { data, isLoading, error } = useQuery({
    queryKey: ['trainee', 'me', 'tests', historyId, type],
    queryFn: () => traineeTestApi.show(historyId, type as TestType),
    enabled: Number.isFinite(historyId) && !!type,
  })

  const [answers, setAnswers] = useState<Record<number, string>>({})
  // Tracked by option *index*, not text — two options can share wording.
  const [selectedOption, setSelectedOption] = useState<Record<number, number>>({})
  const [confirming, setConfirming] = useState(false)
  const [submitError, setSubmitError] = useState<string | null>(null)

  const attemptMutation = useMutation({
    mutationFn: () => traineeTestApi.attempt(historyId, type as TestType, answers),
    onSuccess: () => {
      setSubmitError(null)
      setConfirming(false)
      queryClient.invalidateQueries({ queryKey: ['trainee', 'me', 'tests', historyId, type] })
      queryClient.invalidateQueries({ queryKey: ['trainee', 'me', 'documents'] })
      window.scrollTo({ top: 0, behavior: 'smooth' })
    },
    onError: (err) => {
      setConfirming(false)
      setSubmitError(extractErrorMessage(err, 'Could not submit your answers.'))
    },
  })

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error)} />

  const label = type === 'pre_test' ? 'Pre-Test' : 'Post-Test'
  const back = (
    <Link to="/trainee/documents" className="inline-flex items-center gap-1 text-sm font-medium text-brand-700 hover:underline">
      ← Back to My Documents
    </Link>
  )

  if (!data.exists || data.published === false || !data.test) {
    return (
      <div className="mx-auto max-w-2xl space-y-4">
        {back}
        <Card className="px-5 py-12 text-center">
          <p className="text-3xl" aria-hidden>📝</p>
          <p className="mt-2 text-sm text-slate-600">
            {!data.exists ? 'No test has been set up for this training yet.' : "Your Project Officer is still preparing this test — check back once it's published."}
          </p>
        </Card>
      </div>
    )
  }

  const test = data.test
  const attempt = data.latest_attempt
  const review = data.review

  // ---------- Already taken: results (+ review, if the officer allows it) ----------
  if (attempt) {
    const correct = review ? review.filter((r) => r.is_correct).length : attempt.raw_score
    return (
      <div className="mx-auto max-w-2xl space-y-5">
        {back}
        <div className={clsx('overflow-hidden rounded-2xl text-white shadow-sm', attempt.passed ? 'bg-gradient-to-br from-brand-600 to-emerald-700' : 'bg-gradient-to-br from-amber-500 to-orange-600')}>
          <div className="flex flex-wrap items-center justify-between gap-4 p-6">
            <div>
              <p className="text-xs font-semibold uppercase tracking-widest text-white/80">{label} result</p>
              <h1 className="mt-1 text-lg font-semibold leading-snug">{test.title}</h1>
              <p className="mt-1 text-sm text-white/85">
                {review ? `${correct} of ${review.length} correct` : `Score ${attempt.raw_score} of ${attempt.max_score}`} · passing score {test.passing_score}%
              </p>
            </div>
            <div className="flex h-24 w-24 shrink-0 flex-col items-center justify-center rounded-full bg-white/15 ring-4 ring-white/30">
              <span className="text-3xl font-bold tabular-nums">{attempt.percentage}%</span>
              <span className="text-[11px] font-semibold uppercase tracking-wide">{attempt.passed ? 'Passed' : 'Not passed'}</span>
            </div>
          </div>
          <p className="bg-black/10 px-6 py-2.5 text-xs text-white/90">
            {review
              ? 'Each test can be taken only once. Review your answers below to see where you went wrong.'
              : 'Each test can be taken only once.'}
          </p>
        </div>

        {review ? (
          <div className="space-y-3">
            {review.map((item, i) => <ReviewCard key={item.id} item={item} index={i} />)}
          </div>
        ) : (
          <Card className="px-5 py-8 text-center">
            <p className="text-2xl" aria-hidden>🔒</p>
            <p className="mt-2 text-sm font-medium text-slate-800">Answer review isn't open for this test yet</p>
            <p className="mt-1 text-sm text-slate-500">Your Project Officer decides when you can see the correct answers. Check back later.</p>
          </Card>
        )}
        {back}
      </div>
    )
  }

  // ---------- Not taken yet: answer once ----------
  const unanswered = test.questions.filter((q) => !(answers[q.id!] ?? '').trim()).length

  return (
    <div className="mx-auto max-w-2xl space-y-5">
      {back}
      <div className="rounded-2xl bg-gradient-to-br from-brand-600 to-emerald-700 p-6 text-white shadow-sm">
        <p className="text-xs font-semibold uppercase tracking-widest text-white/80">{label}</p>
        <h1 className="mt-1 text-lg font-semibold leading-snug">{test.title}</h1>
        {test.instructions && <p className="mt-1 text-sm text-white/85">{test.instructions}</p>}
        <div className="mt-4 flex flex-wrap gap-2 text-xs">
          <span className="rounded-full bg-white/15 px-3 py-1">{test.questions.length} questions</span>
          <span className="rounded-full bg-white/15 px-3 py-1">Passing score {test.passing_score}%</span>
          <span className="rounded-full bg-amber-300 px-3 py-1 font-semibold text-amber-950">One attempt only</span>
        </div>
      </div>

      {submitError && <ErrorBlock message={submitError} />}

      {test.questions.map((q, i) => (
        <Card key={q.id} className="p-5">
          <p className="text-sm font-medium text-slate-900">
            <span className="mr-2 inline-flex h-6 w-6 items-center justify-center rounded-full bg-brand-50 text-xs font-semibold text-brand-700">{i + 1}</span>
            {q.question_text}
          </p>
          {q.type === 'multiple_choice' ? (
            <div className="mt-3 space-y-2">
              {(q.options ?? []).map((opt, oi) => {
                const selected = selectedOption[q.id!] === oi
                return (
                  <label
                    key={oi}
                    className={clsx(
                      'flex w-full cursor-pointer items-center gap-3 rounded-xl border px-4 py-3 text-sm transition-colors',
                      selected ? 'border-brand-500 bg-brand-50 text-brand-900 ring-1 ring-brand-500' : 'border-slate-200 text-slate-700 hover:bg-slate-50',
                    )}
                  >
                    <input
                      type="radio"
                      name={`q-${q.id}`}
                      checked={selected}
                      onChange={() => {
                        setSelectedOption((s) => ({ ...s, [q.id!]: oi }))
                        setAnswers((a) => ({ ...a, [q.id!]: opt }))
                      }}
                      className="h-4 w-4 shrink-0 accent-brand-600"
                    />
                    <span className="flex-1">{opt}</span>
                  </label>
                )
              })}
            </div>
          ) : (
            <div className="mt-3">
              <Field label="Your answer">
                <Input value={answers[q.id!] ?? ''} onChange={(e) => setAnswers((a) => ({ ...a, [q.id!]: e.target.value }))} />
              </Field>
            </div>
          )}
        </Card>
      ))}

      <div className="sticky bottom-4 rounded-2xl border border-slate-200 bg-white/95 p-4 shadow-lg backdrop-blur">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <p className="text-sm text-slate-600">
            {unanswered === 0 ? 'All questions answered.' : <><strong>{unanswered}</strong> question{unanswered === 1 ? '' : 's'} not answered yet.</>}
          </p>
          <Button onClick={() => setConfirming(true)} disabled={attemptMutation.isPending}>Submit test</Button>
        </div>
      </div>

      <Modal open={confirming} onClose={() => setConfirming(false)} title="Submit your answers?">
        <p className="text-sm text-slate-600">
          You can take this test <strong>only once</strong>. After submitting you'll see your score and can review each answer, but you
          won't be able to change them.
          {unanswered > 0 && <span className="mt-2 block font-medium text-amber-700">{unanswered} question{unanswered === 1 ? ' is' : 's are'} still unanswered and will be marked wrong.</span>}
        </p>
        <div className="mt-5 flex justify-end gap-2">
          <Button variant="secondary" onClick={() => setConfirming(false)}>Keep answering</Button>
          <Button onClick={() => attemptMutation.mutate()} disabled={attemptMutation.isPending}>
            {attemptMutation.isPending ? 'Submitting…' : 'Submit final answers'}
          </Button>
        </div>
      </Modal>
    </div>
  )
}

function ReviewCard({ item, index }: { item: TestReviewItem; index: number }) {
  return (
    <Card className={clsx('border-l-4 p-5', item.is_correct ? 'border-l-green-500' : 'border-l-red-500')}>
      <div className="flex items-start justify-between gap-3">
        <p className="text-sm font-medium text-slate-900">
          <span className="mr-2 text-slate-400">{index + 1}.</span>
          {item.question_text}
        </p>
        <span className={clsx('shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold', item.is_correct ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-700')}>
          {item.is_correct ? '✓ Correct' : '✗ Wrong'}
        </span>
      </div>

      {item.options && item.options.length > 0 ? (
        <ul className="mt-3 space-y-1.5">
          {item.options.map((opt, oi) => {
            const isAnswer = opt === item.correct_answer
            const isMine = opt === item.your_answer
            return (
              <li
                key={oi}
                className={clsx(
                  'flex items-center justify-between gap-3 rounded-lg border px-3 py-2 text-sm',
                  isAnswer ? 'border-green-300 bg-green-50 text-green-900' : isMine ? 'border-red-300 bg-red-50 text-red-800' : 'border-slate-200 text-slate-500',
                )}
              >
                <span>{opt}</span>
                <span className="shrink-0 text-xs font-semibold">
                  {isAnswer && isMine && 'Your answer ✓'}
                  {isAnswer && !isMine && 'Correct answer'}
                  {!isAnswer && isMine && 'Your answer ✗'}
                </span>
              </li>
            )
          })}
        </ul>
      ) : (
        <div className="mt-3 grid gap-2 text-sm sm:grid-cols-2">
          <p className={clsx('rounded-lg px-3 py-2', item.is_correct ? 'bg-green-50 text-green-900' : 'bg-red-50 text-red-800')}>
            <span className="block text-[11px] font-semibold uppercase tracking-wide opacity-70">Your answer</span>
            {item.your_answer || <em>No answer</em>}
          </p>
          {!item.is_correct && (
            <p className="rounded-lg bg-green-50 px-3 py-2 text-green-900">
              <span className="block text-[11px] font-semibold uppercase tracking-wide opacity-70">Correct answer</span>
              {item.correct_answer}
            </p>
          )}
        </div>
      )}
      {!item.your_answer && item.options && <p className="mt-2 text-xs text-red-600">You didn't answer this question.</p>}
    </Card>
  )
}
