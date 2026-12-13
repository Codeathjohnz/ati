import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom'
import { RequireRole } from './RequireRole'
import RoleRedirect from './RoleRedirect'
import UpdateReloader from './UpdateReloader'
import AdminLayout from './AdminLayout'
import OfficerLayout from './OfficerLayout'
import TraineeLayout from './TraineeLayout'

import Login from '../pages/auth/Login'
import VerifyCertificate from '../pages/public/VerifyCertificate'
import ForgotPassword from '../pages/public/ForgotPassword'
import ResetPassword from '../pages/public/ResetPassword'
import AttendanceScan from '../pages/public/AttendanceScan'
import JoinTraining from '../pages/public/JoinTraining'
import CompetencyFramework from '../pages/public/CompetencyFramework'
import CompetencyStandards from '../pages/shared/CompetencyStandards'

import Dashboard from '../pages/shared/Dashboard'
import Reports from '../pages/shared/Reports'
import HelpCenter from '../pages/shared/HelpCenter'

import AdminUsers from '../pages/admin/Users'
import AdminAuditLogs from '../pages/admin/AuditLogs'
import AdminStorageMonitor from '../pages/admin/StorageMonitor'
import RpRankings from '../pages/admin/RpRankings'

import TraineesList from '../pages/officer/TraineesList'
import TraineeForm from '../pages/officer/TraineeForm'
import TraineeDetail from '../pages/officer/TraineeDetail'
import TrainingPrograms from '../pages/officer/TrainingPrograms'
import OfficerCompetencyGaps from '../pages/officer/CompetencyGaps'
import UpcomingConfirmations from '../pages/officer/UpcomingConfirmations'

import TraineeDashboard from '../pages/trainee/TraineeDashboard'
import MyTrainingHistory from '../pages/trainee/MyTrainingHistory'
import MyDocuments from '../pages/trainee/MyDocuments'
import UpcomingTraining from '../pages/trainee/UpcomingTraining'
import MyActivityHistory from '../pages/trainee/MyActivityHistory'
import TakeTest from '../pages/trainee/TakeTest'
import EvaluationForm from '../pages/trainee/EvaluationForm'
import TrainingEvaluationForm from '../pages/trainee/TrainingEvaluationForm'
import TrainingRecord from '../pages/trainee/TrainingRecord'
import ReEntryPlanForm from '../pages/trainee/ReEntryPlanForm'
import ScanAttendance from '../pages/trainee/ScanAttendance'
import ResourcePersonLayout from './ResourcePersonLayout'
import RpDashboard from '../pages/resource-person/RpDashboard'
import RpTraining from '../pages/resource-person/RpTraining'
import ProgramMonitoring from '../pages/officer/ProgramMonitoring'
import ComplianceTracker from '../pages/officer/ComplianceTracker'

export default function AppRouter() {
  return (
    <BrowserRouter>
      <UpdateReloader />
      <Routes>
        <Route path="/login" element={<Login />} />
        <Route path="/forgot-password" element={<ForgotPassword />} />
        <Route path="/reset-password" element={<ResetPassword />} />
        <Route path="/verify" element={<VerifyCertificate />} />
        <Route path="/verify/:certificateNumber" element={<VerifyCertificate />} />
        <Route path="/attend" element={<AttendanceScan />} />
        <Route path="/join" element={<JoinTraining />} />
        <Route path="/competency-framework" element={<CompetencyFramework />} />
        <Route path="/" element={<RoleRedirect />} />

        {/* Administrator Module */}
        <Route
          path="/admin"
          element={
            <RequireRole roles={['admin']}>
              <AdminLayout />
            </RequireRole>
          }
        >
          <Route index element={<Dashboard title="Administrator Dashboard" />} />
          <Route path="users" element={<AdminUsers />} />
          <Route path="settings" element={<Navigate to="/admin" replace />} />
          <Route path="audit-logs" element={<AdminAuditLogs />} />
          <Route path="storage" element={<AdminStorageMonitor />} />
          <Route path="rp-rankings" element={<RpRankings />} />
          <Route path="competency-standards" element={<CompetencyStandards />} />
          <Route path="training-programs" element={<TrainingPrograms />} />
          <Route path="training-programs/:id" element={<ProgramMonitoring />} />
          <Route path="compliance-tracker" element={<ComplianceTracker />} />
          <Route path="reports" element={<Reports />} />
          <Route path="help" element={<HelpCenter />} />
        </Route>

        {/* Resource Person Module */}
        <Route
          path="/resource-person"
          element={
            <RequireRole roles={['resource_person']}>
              <ResourcePersonLayout />
            </RequireRole>
          }
        >
          <Route index element={<RpDashboard />} />
          <Route path="trainings/:id" element={<RpTraining />} />
        </Route>

        {/* Project Officer Module */}
        <Route
          path="/officer"
          element={
            <RequireRole roles={['admin', 'project_officer']}>
              <OfficerLayout />
            </RequireRole>
          }
        >
          <Route index element={<Dashboard title="Project Officer Dashboard" />} />
          <Route path="trainees" element={<TraineesList />} />
          <Route path="trainees/new" element={<TraineeForm />} />
          <Route path="trainees/:id" element={<TraineeDetail />} />
          <Route path="trainees/:id/edit" element={<TraineeForm />} />
          <Route path="training-programs" element={<TrainingPrograms />} />
          <Route path="training-programs/:id" element={<ProgramMonitoring />} />
          <Route path="compliance-tracker" element={<ComplianceTracker />} />
          <Route path="competency-gaps" element={<OfficerCompetencyGaps />} />
          <Route path="competency-standards" element={<CompetencyStandards />} />
          <Route path="upcoming-confirmations" element={<UpcomingConfirmations />} />
          <Route path="reports" element={<Reports />} />
          <Route path="help" element={<HelpCenter />} />
        </Route>

        {/* Trainee Module */}
        <Route
          path="/trainee"
          element={
            <RequireRole roles={['trainee']}>
              <TraineeLayout />
            </RequireRole>
          }
        >
          <Route index element={<TraineeDashboard />} />
          <Route path="training-history" element={<MyTrainingHistory />} />
          <Route path="available-trainings" element={<Navigate to="/trainee/upcoming-training" replace />} />
          <Route path="documents" element={<MyDocuments />} />
          <Route path="training-history/:trainingHistoryId/tests/:type" element={<TakeTest />} />
          <Route path="training-history/:trainingHistoryId/evaluation" element={<EvaluationForm />} />
          <Route path="training-history/:trainingHistoryId/forms/:form" element={<TrainingEvaluationForm />} />
          <Route path="training-history/:trainingHistoryId/record" element={<TrainingRecord />} />
          <Route path="training-history/:trainingHistoryId/re-entry-plan" element={<ReEntryPlanForm />} />
          <Route path="scan" element={<ScanAttendance />} />
          <Route path="upcoming-training" element={<UpcomingTraining />} />
          <Route path="activity-history" element={<MyActivityHistory />} />
          <Route path="help" element={<HelpCenter />} />
        </Route>

        <Route path="*" element={<RoleRedirect />} />
      </Routes>
    </BrowserRouter>
  )
}
