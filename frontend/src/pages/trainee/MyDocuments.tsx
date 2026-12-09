import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { documentsApi } from '../../api/documents'
import { extractErrorMessage } from '../../api/client'
import { Badge, Card, CardHeader, ComplianceBadge, ErrorBlock, LoadingBlock, ReviewStatusBadge, Button } from '../../components/ui'
import type { DocumentStatusEntry } from '../../types'
import DocumentStatusFilter, { matchesFilter, type DocFilter } from '../../components/DocumentStatusFilter'

const TESTABLE_CODES = new Set(['pre_test', 'post_test'])

export default function MyDocuments() {
  const { data, isLoading, error } = useQuery({ queryKey: ['trainee', 'me', 'documents'], queryFn: documentsApi.myCompliance })
  const [filter, setFilter] = useState<DocFilter>('all')

  if (isLoading) return <LoadingBlock />
  if (error || !data) return <ErrorBlock message={extractErrorMessage(error)} />

  return (
    <div className="space-y-6">
      <div className="flex flex-col items-start gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-xl font-semibold text-slate-900">My Document Status</h1>
          <p className="text-sm text-slate-500">
            Upload each required document — your Project Officer reviews it and approves it, or sends it back if
            something's missing.
          </p>
        </div>
        <ComplianceBadge status={data.overall_status} />
      </div>

      {data.per_training.length > 0 && <DocumentStatusFilter entries={data.per_training} value={filter} onChange={setFilter} />}

      {data.per_training.filter((entry) => entry.documents.some((d) => matchesFilter(d, filter))).map((entry) => (
        <Card key={entry.training_history_id}>
          <CardHeader
            title={
              <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                {entry.training_program_name ?? 'Training'}
                {entry.chain_levels && entry.chain_levels.length > 0 && (
                  <Badge tone="blue">{entry.chain_levels.join(', ')}</Badge>
                )}
                {entry.digital_documents && <Badge tone="green">All online — no uploads</Badge>}
              </span>
            }
            subtitle={entry.date_attended?.slice(0, 10)}
            action={<ComplianceBadge status={entry.overall_status} />}
          />
          <div className="divide-y divide-slate-100">
            {entry.documents.filter((d) => matchesFilter(d, filter)).map((doc) => (
              <DocumentRow key={doc.required_document_id} trainingHistoryId={entry.training_history_id} doc={doc} digital={!!entry.digital_documents} />
            ))}
          </div>
        </Card>
      ))}

      {data.per_training.length > 0 && filter !== 'all' && !data.per_training.some((e) => e.documents.some((d) => matchesFilter(d, filter))) && (
        <Card className="px-5 py-10 text-center text-sm text-slate-400">No documents with this status.</Card>
      )}

      {data.per_training.length === 0 && (
        <Card className="px-5 py-10 text-center text-sm text-slate-400">
          Document tracking will appear here once your first training attendance is recorded.
          <div className="mt-4">
            <Link to="/trainee/scan">
              <Button size="sm">📷 Scan attendance QR</Button>
            </Link>
          </div>
        </Card>
      )}
    </div>
  )
}

/**
 * Documents the system itself has a record of open that record, so a
 * trainee can always see their QR check-in, evaluation forms, profile and
 * online Re-Entry Plan — not just a status badge.
 */
const RECORD_LINKS: Record<string, { section: string; label: string }> = {
  attendance_sheet: { section: 'attendance', label: '🔍 View QR check-in' },
  evaluation_form: { section: 'evaluation', label: '🔍 View evaluation forms' },
  information_sheet: { section: 'profile', label: '🔍 View my details' },
}

function DocumentRow({ trainingHistoryId, doc, digital }: { trainingHistoryId: number; doc: DocumentStatusEntry; digital: boolean }) {
  const queryClient = useQueryClient()
  const fileInputRef = useRef<HTMLInputElement>(null)
  const [uploadError, setUploadError] = useState<string | null>(null)
  const isTestable = TESTABLE_CODES.has(doc.code)

  const uploadMutation = useMutation({
    mutationFn: (file: File) => documentsApi.myUpload(trainingHistoryId, doc.required_document_id, file),
    onSuccess: () => {
      setUploadError(null)
      queryClient.invalidateQueries({ queryKey: ['trainee', 'me', 'documents'] })
    },
    onError: (err) => setUploadError(extractErrorMessage(err, 'Could not upload this file.')),
  })

  function handleFileChange(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0]
    if (file) uploadMutation.mutate(file)
    e.target.value = ''
  }

  return (
    <div className="px-5 py-3 text-sm">
      <div className="flex items-center justify-between gap-3">
        <div>
          <span className="text-slate-700">{doc.name}</span>
          {doc.remarks && <p className="mt-0.5 text-xs text-slate-400">{doc.remarks}</p>}
        </div>
        <div className="flex items-center gap-2">
          <ReviewStatusBadge submitted={doc.submitted} status={doc.review_status} />
        </div>
      </div>
      <div className="mt-2 flex flex-wrap items-center gap-2">
        {RECORD_LINKS[doc.code] && (
          <Link to={`/trainee/training-history/${trainingHistoryId}/record#${RECORD_LINKS[doc.code].section}`}>
            <Button size="sm" variant="secondary">{RECORD_LINKS[doc.code].label}</Button>
          </Link>
        )}
        {doc.code === 're_entry_plan' && (doc.answers || doc.review_status !== 'approved') && (
          <Link to={`/trainee/training-history/${trainingHistoryId}/re-entry-plan`}>
            <Button size="sm" variant={doc.answers ? 'secondary' : 'primary'}>
              {doc.answers ? '🔍 View my plan' : 'Fill in online'}
            </Button>
          </Link>
        )}
        {/* Digital-only: a training with no online test has nothing to take. */}
        {isTestable && !(digital && !doc.test_taken && doc.review_status === 'approved') && (
          <Link to={`/trainee/training-history/${trainingHistoryId}/tests/${doc.code}`}>
            <Button size="sm" variant={doc.test_taken ? 'secondary' : 'primary'}>
              {doc.test_taken ? '🔍 View result' : 'Take Test'}
            </Button>
          </Link>
        )}
        {doc.has_attachment && (
          <Button size="sm" variant="ghost" onClick={() => documentsApi.download(trainingHistoryId, doc.required_document_id, 'me')}>
            View My Upload
          </Button>
        )}
        {/* A test taken online is final; a digital-only training takes no uploads at all. */}
        {!digital && !(isTestable && doc.test_taken) && (
          <label className="cursor-pointer">
            <input ref={fileInputRef} type="file" accept=".jpg,.jpeg,.png,.pdf" className="hidden" onChange={handleFileChange} />
            <span className="inline-flex items-center rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
              {uploadMutation.isPending ? 'Uploading…' : isTestable ? 'Upload a photo instead' : doc.has_attachment ? 'Replace upload' : 'Upload'}
            </span>
          </label>
        )}
      </div>
      {uploadError && <p className="mt-1.5 text-xs text-red-600">{uploadError}</p>}

    </div>
  )
}
