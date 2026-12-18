import type { AttendanceSummary } from '../api/monitoring'
export type Role = 'admin' | 'project_officer' | 'trainee' | 'resource_person'

export interface User {
  id: number
  name: string
  username: string
  email: string
  role: Role
  is_active: boolean
  trainee_profile?: TraineeProfile | null
  trainee_profile_id?: number | null
  created_at?: string
}

export type Sex = 'Male' | 'Female'

export type ChainLevel = 'Production' | 'Post-Harvest' | 'Processing' | 'Marketing' | 'Consumption'

export type EducationalLevel = 'Elementary' | 'High School' | 'Vocational' | 'College' | 'Post Graduate'

export type IncomeClass = '1st Class' | '2nd Class' | '3rd Class' | '4th Class' | '5th Class' | '6th Class'

export type TrainingStatus = 'upcoming' | 'ongoing' | 'completed' | 'cancelled'

export interface TraineeProfile {
  id: number
  user_id: number | null
  first_name: string
  middle_name: string | null
  last_name: string
  suffix: string | null
  full_name: string
  sex: Sex | null
  birthdate: string | null
  age: number | null
  contact_number: string | null
  email: string | null
  address_line: string | null
  barangay: string | null
  city_municipality: string | null
  province: string | null
  region: string | null
  lgu_income_class: IncomeClass | null
  educational_level: EducationalLevel | null
  organization_affiliation: string | null
  occupation: string | null
  year_last_attended?: string | null
  training_count?: number
  has_login: boolean
  /** Sent by the trainee list only; null when there is no account. */
  account_active?: boolean | null
  /** "rp_evaluation_dataset" when created from the imported RP evaluation forms. */
  source?: string | null
  created_at?: string
  updated_at?: string
}

export interface TrainingTopic {
  name: string
  duration?: string | null
  /** The Resource Person who delivers this topic (one of the training's resource_persons). */
  resource_person?: string | null
}

export interface TrainingProgram {
  id: number
  name: string
  /** Code from ATI's TMIS, printed on the certificates — none are released until it's set. */
  tmis_code?: string | null
  description: string | null
  resource_person_name: string | null
  /** Every Resource Person of the training, in order. */
  resource_persons?: string[]
  topics: TrainingTopic[] | null
  /** Evaluation forms participants must fill — the officer's checklist. */
  required_evaluations?: EvaluationCode[]
  /** Trainees complete every document online; uploads are turned off. */
  digital_documents?: boolean
  chain_levels: ChainLevel[]
  venue: string | null
  /** Most participants the training takes; later joiners go to the waiting list. Null = no limit. */
  max_participants?: number | null
  /** Length of one session (morning or afternoon), in hours. */
  hours_per_session?: number
  /** Hours a participant must attend to complete the training; null = the whole schedule. */
  required_hours?: number | null
  scheduled_hours?: number
  session_count?: number
  training_course_id?: number | null
  training_course?: { id: number; name: string; chain_level: ChainLevel; is_required: boolean; commodity: string | null } | null
  poster_url?: string | null
  start_date: string
  end_date: string | null
  status: TrainingStatus
  is_posted: boolean
  created_by: number | null
  attendee_count?: number
  registration_count?: number
  created_at?: string
}

export interface TrainingRegistration {
  id: number
  trainee_id: number
  training_program_id: number
  registered_at: string
  status?: 'selected' | 'waitlisted'
  training_program?: TrainingProgram
  trainee?: TraineeProfile
}

export interface TrainingHistoryRecord {
  id: number
  trainee_id: number
  training_program_id: number
  training_program?: TrainingProgram
  chain_levels: ChainLevel[]
  date_attended: string
  remarks: string | null
  created_at?: string
}

export interface RequiredDocument {
  id: number
  code: string
  name: string
  is_active?: boolean
  sort_order?: number
}

export type ReviewStatus = 'pending' | 'approved' | 'needs_revision'

export interface DocumentStatusEntry {
  required_document_id: number
  code: string
  name: string
  submitted: boolean
  date_submitted: string | null
  review_status: ReviewStatus
  remarks: string | null
  has_attachment: boolean
  attachment_name: string | null
  test_taken?: boolean
  /** A Re-Entry Plan filled in online (question key => answer). */
  answers?: Record<string, string> | null
}

export interface TrainingComplianceEntry {
  training_history_id: number
  training_program_id: number
  training_program_name?: string
  chain_levels?: ChainLevel[] | null
  date_attended?: string
  /** The training is "digital documents only": completed online, no uploads. */
  digital_documents?: boolean
  documents: DocumentStatusEntry[]
  overall_status: 'Passed' | 'Incomplete' | 'Not Tracked'
}

export interface ReEntryPlan {
  answers: Record<string, string> | null
  submitted: boolean
  /** Submitted as an uploaded file rather than online. */
  uploaded: boolean
  review_status: ReviewStatus | null
  date_submitted: string | null
  remarks: string | null
  questions: Record<string, string>
}

/** What the system recorded for one training: the QR check-in, forms, profile, Re-Entry Plan. */
export interface TrainingRecord {
  training_history_id: number
  training_program_id: number
  training_program_name: string | null
  digital_documents: boolean
  attendance: { date_attended: string | null; recorded_at: string | null; via_qr: boolean; venue: string | null } & AttendanceSummary
  /** Finished / Incomplete for this training, with what is still missing. */
  progress?: { status: 'Finished' | 'Incomplete' | 'Not Tracked'; missing: string[] }
  evaluation_forms: EvaluationFormStatus[]
  profile: { field: string; label: string; value: string | null }[]
  profile_missing: string[]
  re_entry_plan: ReEntryPlan
}

export interface DocumentComplianceSummary {
  per_training: TrainingComplianceEntry[]
  overall_status: 'Passed' | 'Incomplete' | 'No Records' | 'Not Tracked'
}

export type GapStatus = 'Complete' | 'Incomplete (Gap)' | 'Partially Complete (Gap)' | 'Not Required'
export type CompetencyLevel = 'Foundational' | 'Developmental' | 'Advanced'

export interface ChainLevelGap {
  chain_level: ChainLevel
  required: boolean
  completed: boolean
  status: GapStatus
  required_courses?: number
  completed_courses?: number
}

export interface CompetencyCourseStatus {
  id: number
  name: string
  chain_level: ChainLevel
  is_required: boolean
  attended: boolean
  next_program: { id: number; name: string; start_date: string | null } | null
}

export interface CommodityCompetency {
  id: number
  name: string
  chain_levels: ChainLevelGap[]
  required_count: number
  completed_count: number
  percent: number | null
  competency_level: CompetencyLevel | null
  courses: CompetencyCourseStatus[]
  missing_courses: CompetencyCourseStatus[]
  gaps: ChainLevel[]
}

export interface CompetencyGapSummary {
  /** 'standard' = per-commodity competency standards; 'default' = all five chain levels (Table 5 default). */
  basis?: 'standard' | 'default'
  chain_levels: ChainLevelGap[]
  gap_count: number
  gaps: ChainLevel[]
  has_gaps: boolean
  commodities?: CommodityCompetency[]
  missing_course_count?: number
  overall_percent?: number | null
}

export type ConfirmationStatus = 'pending' | 'confirmed' | 'declined'

export interface TrainingConfirmation {
  id: number
  trainee_id: number
  training_program_id: number
  status: ConfirmationStatus
  confirmed_at: string | null
  training_program?: TrainingProgram
  trainee?: TraineeProfile
}

export interface ActivityLogEntry {
  id: number
  user_id: number | null
  action: string
  subject_type: string | null
  subject_id: number | null
  description: string | null
  meta: Record<string, unknown> | null
  created_at: string
  user?: { id: number; name: string; role: Role }
}

export interface ActivityHistory {
  trainee: TraineeProfile
  training_history: TrainingHistoryRecord[]
  document_compliance: DocumentComplianceSummary
  competency_gaps: CompetencyGapSummary
  confirmations: TrainingConfirmation[]
  activity_log: ActivityLogEntry[]
  /** Evaluation forms each attended training asks for, keyed by training history id. */
  evaluation_forms?: Record<number, EvaluationFormStatus[]>
}

// --- Evaluation forms (the officer's checklist per training) ---

export type EvaluationCode = 'learnings_insights' | 'participant_feedback' | 'rp_evaluation' | 'overall_evaluation'

export type EvaluationField =
  | { key: string; type: 'text'; label: string; required: boolean }
  | { key: string; type: 'choice'; label: string; required: boolean; options: string[] }
  | {
      key: string
      type: 'likert'
      label: string
      required: boolean
      scale: Record<string, string>
      items: Record<string, string>
      optional_items?: string[]
      note?: string
    }

export interface EvaluationFormDef {
  code: EvaluationCode
  title: string
  form_number: string | null
  short: string
  description: string
  fields: EvaluationField[]
}

export interface EvaluationFormStatus {
  code: EvaluationCode
  title: string
  short: string
  submitted: boolean
  submitted_at: string | null
  /** RP evaluation only: one per Resource Person. */
  progress?: { done: number; total: number }
}

/** A Resource Person of a training the trainee attended, as the RP evaluation screen sees it. */
export interface RpToEvaluate {
  name: string | null
  submitted: boolean
  submitted_at: string | null
  topics: TrainingTopic[]
}

export type EvaluationAnswers = Record<string, string | null | Record<string, number | null>>

export interface EvaluationSummary {
  required: EvaluationCode[]
  participants: Array<{
    training_history_id: number
    trainee_id: number
    name: string | null
    imported: boolean
    forms: Partial<Record<EvaluationCode, boolean>>
  }>
  forms: Array<{
    code: EvaluationCode
    title: string
    submitted: number
    total: number
    ratings: Array<{ label: string; average: number | null }>
    texts: Array<{ label: string; answers: string[] }>
    choices: Array<{ label: string; counts: Array<{ option: string; count: number }> }>
    /** RP evaluation only: each Resource Person's own results. */
    by_resource_person?: Array<{
      name: string
      submitted: number
      ratings: Array<{ label: string; average: number | null }>
      texts: Array<{ label: string; answers: string[] }>
    }>
  }>
}

export interface MetaData {
  chain_levels: ChainLevel[]
  educational_levels: EducationalLevel[]
  income_classes: IncomeClass[]
  training_statuses: TrainingStatus[]
  required_documents: RequiredDocument[]
  provinces: string[]
}

export interface Location {
  id: number
  region: string
  province: string
  city_municipality: string
  lgu_income_class: IncomeClass | null
}

export interface PaginatedResponse<T> {
  data: T[]
  meta: {
    current_page: number
    last_page: number
    total: number
    per_page?: number
  }
  links?: Record<string, string | null>
}

export interface DashboardStats {
  total_trainees: number
  total_training_programs: number
  total_attendances: number
  document_compliance: {
    submitted: number
    missing: number
    submission_rate: number
  }
  trainings_by_chain_level: Record<string, number>
  trainings_by_status: Record<string, number>
  trainees_by_sex: Record<string, number>
  users_by_role: Record<string, number>
  recent_trainees: Array<{ id: number; first_name: string; last_name: string; created_at: string }>
  competency_gap_coverage: Array<{ chain_level: ChainLevel; completed: number; gap: number }>
  attendance_trend: Array<{ month: string; total: number }>
  trainees_by_province: Record<string, number>
  /** Portal attendance records: Finished vs Incomplete, compliance, hours and absences. */
  training_progress?: {
    records: number
    finished: number
    incomplete: number
    documents_passed: number
    documents_incomplete: number
    attendance_tracked: number
    average_hours: number | null
    total_absences: number
    missing_time_out: number
    attendance_complete: number
    top_missing: Array<{ label: string; total: number }>
  }
  province_completion_ranking: Array<{
    province: string
    total_trainees: number
    completed_trainees: number
    completion_rate: number
  }>
}

export type TestType = 'pre_test' | 'post_test'

export type QuestionType = 'multiple_choice' | 'fill_blank' | 'identification'

export interface TestQuestion {
  id?: number
  type: QuestionType
  question_text: string
  options: string[] | null
  correct_answer?: string
  points: number
  sort_order?: number
}

export interface TrainingProgramTest {
  id: number
  training_program_id: number
  type: TestType
  title: string
  instructions: string | null
  passing_score: number
  is_published: boolean
  allow_review?: boolean
  questions: TestQuestion[]
}

export interface TestAttemptResult {
  id: number
  raw_score: number
  max_score: number
  percentage: number
  passed: boolean
  attempted_at: string
  answers: Record<string, string>
}

export type TopicRelevance = 'Very Relevant' | 'Somewhat relevant' | 'Not at all relevant'
export type TopicTimeAllocation = 'Just right' | 'Need improvement'
export type TopicMethodology = 'Effective' | 'Not Effective'

export interface TopicRating {
  topic: string
  relevance: TopicRelevance
  time_allocation: TopicTimeAllocation
  suggested_time?: string | null
  methodology: TopicMethodology
  suggested_methodology?: string | null
}

export const LIKERT_CRITERIA: Array<{ key: string; label: string }> = [
  { key: 'clarity_objectives', label: 'Clarity of the topic objectives at the beginning' },
  { key: 'topic_organization', label: 'Organization/sequencing of topic' },
  { key: 'clarity_presentation', label: 'Clarity of topic/ideas presented/discussed' },
  { key: 'instructional_aids_quality', label: 'Quality and effectiveness of instructional aids used' },
  { key: 'teaching_ability', label: 'Ability to teach/communicate ideas' },
  { key: 'question_answering_ability', label: 'Ability to answer questions' },
  { key: 'participant_interest', label: 'Ability to arouse/sustain interest' },
  { key: 'time_management', label: 'Ability to manage time' },
  { key: 'topic_ending', label: 'How the topic was ended' },
  { key: 'overall_satisfaction', label: 'Overall level of satisfaction' },
]

export interface RpEvaluation {
  id: number
  trainee_id: number
  training_history_id: number
  /** Which RP this evaluation is for (null: an older whole-training evaluation). */
  resource_person?: string | null
  topic_ratings: TopicRating[]
  clarity_objectives: number
  topic_organization: number
  clarity_presentation: number
  instructional_aids_quality: number
  teaching_ability: number
  question_answering_ability: number
  participant_interest: number
  time_management: number
  topic_ending: number
  overall_satisfaction: number
  liked_about_rp: string | null
  disliked_about_rp: string | null
  other_remarks: string | null
  created_at?: string
}

export type RpEvaluationPayload = Omit<RpEvaluation, 'id' | 'trainee_id' | 'training_history_id' | 'created_at'>
