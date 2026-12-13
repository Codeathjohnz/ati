import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { usersApi, type UserPayload } from '../../api/users'
import { extractErrorMessage, fieldErrors } from '../../api/client'
import { monitoringApi } from '../../api/monitoring'
import { useAuth } from '../../context/AuthContext'
import type { Role, User } from '../../types'
import {
  Badge,
  Button,
  Card,
  ErrorBlock,
  Field,
  Input,
  LoadingBlock,
  Modal,
  Pagination,
  PasswordInput,
  Select,
} from '../../components/ui'

const roleLabels: Record<Role, string> = {
  admin: 'Administrator',
  project_officer: 'Project Officer',
  trainee: 'Trainee',
  resource_person: 'Resource Person',
}

const FIELD_LABELS: Record<string, string> = { name: 'Full Name', username: 'Username', email: 'Email', role: 'Role', password: 'Password' }

const emptyForm: UserPayload = { name: '', username: '', email: '', role: 'project_officer', password: '' }

export default function AdminUsers() {
  const queryClient = useQueryClient()
  const [page, setPage] = useState(1)
  const [roleFilter, setRoleFilter] = useState<string>('')
  const [q, setQ] = useState('')
  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState<User | null>(null)
  const [form, setForm] = useState<UserPayload>(emptyForm)
  const [formError, setFormError] = useState<string | null>(null)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [notice, setNotice] = useState<string | null>(null)
  const [pendingDelete, setPendingDelete] = useState<User | null>(null)
  const [deleteError, setDeleteError] = useState<string | null>(null)
  const { user: currentUser } = useAuth()

  const { data, isLoading, error } = useQuery({
    queryKey: ['admin', 'users', { page, roleFilter, q }],
    queryFn: () => usersApi.list({ page, role: (roleFilter || undefined) as Role | undefined, q: q || undefined }),
  })

  const { data: rpNames } = useQuery({ queryKey: ['resource-person-names'], queryFn: monitoringApi.rpNames, enabled: modalOpen && form.role === 'resource_person' })

  const showErrors = (err: unknown) => {
    const byField = fieldErrors(err)
    setErrors(byField)
    setFormError(Object.keys(byField).length ? null : extractErrorMessage(err, 'The account could not be saved. Please try again.'))
  }

  const createMutation = useMutation({
    mutationFn: usersApi.create,
    onSuccess: (_d, vars) => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'users'] })
      setNotice(`${roleLabels[vars.role]} account for ${vars.name} was created. They can sign in with the username "${vars.username}".`)
      closeModal()
    },
    onError: showErrors,
  })

  const updateMutation = useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Partial<UserPayload> }) => usersApi.update(id, payload),
    onSuccess: (_d, vars) => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'users'] })
      setNotice(`Changes to ${vars.payload.name ?? 'the account'} were saved.`)
      closeModal()
    },
    onError: showErrors,
  })

  const toggleActiveMutation = useMutation({
    mutationFn: (u: User) => (u.is_active ? usersApi.deactivate(u.id) : usersApi.activate(u.id)),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['admin', 'users'] }),
  })

  const deleteMutation = useMutation({
    mutationFn: (u: User) => usersApi.remove(u.id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'users'] })
      setPendingDelete(null)
    },
    onError: (err) => setDeleteError(extractErrorMessage(err, 'Could not delete this account.')),
  })

  function openDeleteConfirm(u: User) {
    setDeleteError(null)
    setPendingDelete(u)
  }

  function openCreate() {
    setEditing(null)
    setForm(emptyForm)
    setFormError(null)
    setErrors({})
    setModalOpen(true)
  }

  function openEdit(u: User) {
    setEditing(u)
    setForm({ name: u.name, username: u.username, email: u.email, role: u.role, password: '' })
    setFormError(null)
    setErrors({})
    setModalOpen(true)
  }

  function closeModal() {
    setModalOpen(false)
  }

  function handleSubmit() {
    setFormError(null)
    setNotice(null)
    // Catch the common mistakes before sending, with the same plain messages.
    const local: Record<string, string> = {}
    if (!form.name.trim()) local.name = form.role === 'resource_person' ? 'Choose or type the Resource Person\'s name.' : 'Enter the person\'s full name.'
    if (!form.username.trim()) local.username = 'Enter a username — this is what they type to sign in.'
    else if (/\s/.test(form.username)) local.username = 'The username cannot contain spaces (example: juan.delacruz).'
    if (!form.email.trim()) local.email = 'Enter an email address — password-reset links are sent there.'
    else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email)) local.email = `"${form.email}" is not a valid email address (example: name@gmail.com).`
    if (!editing && !form.password) local.password = 'Enter a password for the new account.'
    else if (form.password && form.password.length < 8) local.password = 'The password must be at least 8 characters long.'
    setErrors(local)
    if (Object.keys(local).length) return

    if (editing) {
      const payload: Partial<UserPayload> = { ...form }
      if (!payload.password) delete payload.password
      updateMutation.mutate({ id: editing.id, payload })
    } else {
      createMutation.mutate(form)
    }
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-semibold text-slate-900">User Accounts</h1>
          <p className="text-sm text-slate-500">Manage Administrator, Project Officer, Resource Person and Trainee login accounts.</p>
        </div>
        <Button onClick={openCreate}>+ New Account</Button>
      </div>

      <Card>
        <div className="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3">
          <Input placeholder="Search name, username, email…" value={q} onChange={(e) => { setQ(e.target.value); setPage(1) }} className="max-w-xs" />
          <Select value={roleFilter} onChange={(e) => { setRoleFilter(e.target.value); setPage(1) }} className="max-w-[200px]">
            <option value="">All Roles</option>
            <option value="admin">Administrator</option>
            <option value="project_officer">Project Officer</option>
            <option value="trainee">Trainee</option>
            <option value="resource_person">Resource Person</option>
          </Select>
        </div>
        {notice && <p className="border-b border-green-100 bg-green-50 px-5 py-2.5 text-sm text-green-800">✓ {notice}</p>}

        {isLoading && <LoadingBlock />}
        {error && <div className="p-5"><ErrorBlock message={extractErrorMessage(error)} /></div>}

        {data && (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                  <tr>
                    <th className="px-5 py-2.5">Name</th>
                    <th className="px-5 py-2.5">Username</th>
                    <th className="px-5 py-2.5">Email</th>
                    <th className="px-5 py-2.5">Role</th>
                    <th className="px-5 py-2.5">Status</th>
                    <th className="px-5 py-2.5" />
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {data.data.map((u) => (
                    <tr key={u.id}>
                      <td className="px-5 py-3 font-medium text-slate-800">{u.name}</td>
                      <td className="px-5 py-3 text-slate-600">{u.username}</td>
                      <td className="px-5 py-3 text-slate-600">{u.email}</td>
                      <td className="px-5 py-3 text-slate-600">{roleLabels[u.role]}</td>
                      <td className="px-5 py-3">
                        <Badge tone={u.is_active ? 'green' : 'red'}>{u.is_active ? 'Active' : 'Deactivated'}</Badge>
                      </td>
                      <td className="px-5 py-3 text-right">
                        <div className="flex justify-end gap-2">
                          <Button size="sm" variant="secondary" onClick={() => openEdit(u)}>Edit</Button>
                          <Button
                            size="sm"
                            variant={u.is_active ? 'danger' : 'secondary'}
                            onClick={() => toggleActiveMutation.mutate(u)}
                          >
                            {u.is_active ? 'Deactivate' : 'Activate'}
                          </Button>
                          {u.id !== currentUser?.id && (
                            <Button size="sm" variant="secondary" className="text-red-600" onClick={() => openDeleteConfirm(u)}>
                              Delete
                            </Button>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))}
                  {data.data.length === 0 && (
                    <tr>
                      <td colSpan={6} className="px-5 py-10 text-center text-sm text-slate-400">No accounts found.</td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
            <Pagination page={data.meta.current_page} lastPage={data.meta.last_page} onChange={setPage} />
          </>
        )}
      </Card>

      <Modal open={pendingDelete !== null} onClose={() => setPendingDelete(null)} title="Delete this account?">
        {pendingDelete && (
          <>
            <p className="text-sm text-slate-600">
              This permanently deletes the login for <strong>{pendingDelete.name}</strong> ({pendingDelete.username}). They
              won't be able to sign in again. This can't be undone.
            </p>
            {pendingDelete.role === 'trainee' && (
              <p className="mt-2 text-sm text-slate-500">
                Their trainee profile, training history and documents are kept — only the login is removed.
              </p>
            )}
            <p className="mt-2 text-sm text-slate-500">
              To just block access for now, use <span className="font-medium text-slate-700">Deactivate</span> instead.
            </p>
            {deleteError && (
              <div className="mt-3">
                <ErrorBlock message={deleteError} />
              </div>
            )}
            <div className="mt-5 flex justify-end gap-2">
              <Button variant="secondary" size="sm" onClick={() => setPendingDelete(null)} disabled={deleteMutation.isPending}>
                Cancel
              </Button>
              <Button variant="danger" size="sm" onClick={() => deleteMutation.mutate(pendingDelete)} disabled={deleteMutation.isPending}>
                {deleteMutation.isPending ? 'Deleting…' : 'Delete'}
              </Button>
            </div>
          </>
        )}
      </Modal>

      <Modal open={modalOpen} onClose={closeModal} title={editing ? 'Edit Account' : 'New Account'}>
        <div className="space-y-4">
          {formError && <ErrorBlock message={formError} />}
          {Object.keys(errors).length > 0 && (
            <div className="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">
              <p className="font-medium">The account was not saved. Please fix:</p>
              <ul className="mt-1 list-disc space-y-0.5 pl-5">
                {Object.entries(errors).map(([k, v]) => <li key={k}><span className="font-medium">{FIELD_LABELS[k] ?? k}:</span> {v}</li>)}
              </ul>
            </div>
          )}
          <Field label="Role">
            <Select value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value as Role })}>
              <option value="admin">Administrator</option>
              <option value="project_officer">Project Officer</option>
              <option value="resource_person">Resource Person</option>
              <option value="trainee">Trainee</option>
            </Select>
          </Field>
          <Field label={form.role === 'resource_person' ? 'Resource Person name (as written in the trainings)' : 'Full Name'} error={errors.name}>
            <Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} list={form.role === 'resource_person' ? 'rp-names' : undefined} required />
          </Field>
          {form.role === 'resource_person' && (
            <>
              <datalist id="rp-names">{(rpNames ?? []).map((n) => <option key={n} value={n} />)}</datalist>
              <p className="-mt-2 text-xs text-slate-500">Pick the name from the list so the account is linked to the trainings this Resource Person handled and to their evaluation ratings.</p>
            </>
          )}
          <Field label="Username" error={errors.username}>
            <Input value={form.username} onChange={(e) => setForm({ ...form, username: e.target.value })} placeholder="e.g. juan.delacruz" required />
          </Field>
          <Field label="Email" error={errors.email}>
            <Input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} required />
          </Field>
          <Field label={editing ? 'New Password (leave blank to keep current)' : 'Password'} error={errors.password}>
            <PasswordInput
              value={form.password}
              onChange={(e) => setForm({ ...form, password: e.target.value })}
              required={!editing}
            />
          </Field>
          <p className="-mt-2 text-xs text-slate-500">At least 8 characters. Usernames and emails must not be used by another account.</p>
          <Button
            className="w-full"
            onClick={handleSubmit}
            disabled={createMutation.isPending || updateMutation.isPending}
          >
            {editing ? 'Save Changes' : 'Create Account'}
          </Button>
        </div>
      </Modal>
    </div>
  )
}
