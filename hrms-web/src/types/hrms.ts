export interface RoleInfo {
  id: number;
  name: string;
  label: string;
  description?: string;
  users_count?: number;
  permissions?: Array<{
    id: number;
    code: string;
    module: string;
    description: string;
  }>;
}

export interface AuthUser {
  id: number;
  username: string;
  name: string;
  email: string;
  is_active: boolean;
  last_login_at: string | null;
  role: RoleInfo | null;
  permissions: string[];
  employee: {
    id: number;
    employee_code: string;
    full_name: string;
    department: string | null;
    designation: string | null;
  } | null;
}

export interface AppConfig {
  company_name: string;
  company_tagline: string;
  branch_name?: string;
  region?: 'uae' | 'india' | string;
  timezone: string;
  currency: string;
}

export interface DepartmentItem {
  id: number;
  code: string;
  name: string;
  legacy_category: string | null;
  is_active: boolean;
  employees_count?: number;
  designations?: DesignationItem[];
}

export interface DesignationItem {
  id: number;
  department_id: number | null;
  title: string;
  is_active: boolean;
  department?: {
    id: number;
    code: string;
    name: string;
  } | null;
}

export interface UserRecord {
  id: number;
  username: string;
  name: string;
  email: string;
  role_id: number;
  employee_id: number | null;
  is_active: boolean;
  last_login_at: string | null;
  created_at: string;
  role: RoleInfo | null;
  employee?: {
    id: number;
    employee_code: string;
    full_name: string;
  } | null;
}

export interface AuditLogRecord {
  id: number;
  event_type: string;
  auditable_type: string | null;
  auditable_id: number | null;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  ip_address: string | null;
  created_at_utc: string | null;
  created_at_dubai: string | null;
  actor: {
    id: number;
    username: string;
    name: string;
  } | null;
}

export interface SystemSettingItem {
  id: number;
  group_key: string;
  setting_key: string;
  value_json: Record<string, unknown>;
  updated_at: string;
}

export interface DashboardSummary {
  dubai_time: string;
  timezone: string;
  role: string;
  modules_ready: Record<string, boolean>;
  organization?: {
    active_departments: number;
    active_employees: number;
  };
  team?: {
    direct_reports: number;
  };
  attendance_today?: {
    date: string;
    present: number;
    absent: number;
    late: number;
  };
  leave_overview?: {
    pending_requests: number;
  };
  leave_balance_overview?: {
    year: number;
    employees_tracked: number;
    total_remaining_annual_days: string;
  };
  my_leave_balances?: Array<{
    leave_type_id: number;
    code: string;
    name: string;
    is_paid: boolean;
    entitled_days: string;
    consumed_days: string;
    remaining_days: string;
  }>;
  expiry_alerts_unread?: number;
  financial?: {
    currency: string;
    monthly_payroll_expense: string | null;
    payroll_status: string;
  };
}

export interface PaginatedResponse<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export interface EmployeeRecord {
  id: number;
  employee_code: string;
  biometric_pin: string | null;
  full_name: string;
  department_id: number;
  designation_id: number;
  reporting_manager_id: number | null;
  employment_type: string;
  employment_status: 'active' | 'resigned' | 'terminated';
  date_of_joining: string;
  last_working_day: string | null;
  passport_number: string | null;
  passport_expiry: string | null;
  visa_type: string | null;
  visa_expiry: string | null;
  emirates_id_number: string | null;
  emirates_id_expiry: string | null;
  phone: string | null;
  email: string | null;
  residential_address: string | null;
  emergency_contact_name: string | null;
  emergency_contact_phone: string | null;
  bank_name: string | null;
  iban: string | null;
  department?: { id: number; code: string; name: string };
  designation?: { id: number; title: string };
  reporting_manager?: { id: number; employee_code: string; full_name: string } | null;
  user?: { id: number; username: string; is_active: boolean; role_id: number } | null;
  employment_history?: EmploymentHistoryItem[];
}

export interface EmploymentHistoryItem {
  id: number;
  change_type: string;
  employment_type: string | null;
  employment_status: string | null;
  effective_from: string;
  effective_to: string | null;
  notes: string | null;
  department?: { id: number; name: string } | null;
  designation?: { id: number; title: string } | null;
  reporting_manager?: { id: number; employee_code: string; full_name: string } | null;
  changed_by?: { id: number; username: string; name: string } | null;
}

export interface EmployeeDocumentRecord {
  id: number;
  document_uuid: string;
  employee_id: number;
  category: 'passport' | 'emirates_id' | 'visa' | 'contract' | 'certificate' | 'other';
  title: string;
  original_filename: string;
  mime_type: string;
  file_size_bytes: number;
  expiry_date: string | null;
  version: number;
  is_current: boolean;
  created_at: string;
  uploaded_by?: { id: number; username: string; name: string } | null;
}

export interface SalaryComponentItem {
  id: number;
  code: string;
  name: string;
  component_type: 'earning' | 'deduction';
  is_basic: boolean;
  is_fixed: boolean;
}

export interface EmployeeSalaryStructureRecord {
  id: number;
  employee_id: number;
  effective_from: string;
  effective_to: string | null;
  basic_salary: string;
  gross_salary: string;
  revision_reason: string | null;
  status: 'active' | 'superseded' | 'pending_approval';
  items: Array<{
    id: number;
    salary_component_id: number;
    amount: string;
    component: SalaryComponentItem;
  }>;
  prepared_by?: { id: number; username: string; name: string } | null;
}

export interface ExpiryReportRow {
  source: 'profile' | 'document_vault';
  item_type: string;
  reference: string | null;
  employee_id: number;
  employee_code: string;
  full_name: string;
  department: string | null;
  expiry_date: string;
  days_remaining: number;
  status: 'expired' | 'expiring_soon';
}

export interface AttendanceStatusItem {
  id: number;
  code: string;
  label: string;
  is_paid: boolean;
  is_system: boolean;
}

export interface ShiftScheduleItem {
  id: number;
  name: string;
  department_id: number | null;
  start_time: string;
  end_time: string;
  is_overnight: boolean;
  grace_late_minutes: number;
  grace_early_minutes: number;
  duplicate_punch_window_minutes: number;
  weekly_off_days: string[];
  is_default: boolean;
  department?: { id: number; code: string; name: string } | null;
}

export interface HolidayItem {
  id: number;
  holiday_date: string;
  name: string;
  department_id: number | null;
  department?: { id: number; code: string; name: string } | null;
}

export interface AttendanceDailyItem {
  id: number;
  employee_id: number;
  attendance_date: string;
  check_in_dubai: string | null;
  check_out_dubai: string | null;
  worked_minutes: number;
  late_minutes: number;
  early_departure_minutes: number;
  overtime_minutes: number;
  status: string;
  source: string;
  notes: string | null;
  is_locked: boolean;
  employee?: {
    id: number;
    employee_code: string;
    full_name: string;
    department?: { id: number; name: string };
  };
  shift?: { id: number; name: string } | null;
}

export interface AttendanceCorrectionItem {
  id: number;
  attendance_daily_record_id: number;
  original_snapshot: Record<string, unknown>;
  proposed_snapshot: Record<string, unknown>;
  reason: string;
  status: 'pending' | 'approved' | 'rejected';
  review_notes: string | null;
  created_at: string;
  daily_record?: {
    id: number;
    attendance_date: string;
    employee?: { id: number; employee_code: string; full_name: string };
  };
  requested_by?: { id: number; username: string; name: string } | null;
  reviewed_by?: { id: number; username: string; name: string } | null;
}

export interface MonthlyAttendanceSummaryRow {
  employee_id: number;
  employee_code: string;
  full_name: string;
  department: string | null;
  days_recorded: number;
  present_days: number;
  late_days: number;
  absent_days: number;
  half_days: number;
  leave_days: number;
  holiday_days: number;
  weekly_off_days: number;
  incomplete_days: number;
  total_worked_minutes: number;
  total_late_minutes: number;
  total_early_departure_minutes: number;
  total_overtime_minutes: number;
}

export interface BiometricSyncLogItem {
  id: number;
  sync_batch_uuid: string;
  source: string;
  started_at: string;
  completed_at: string | null;
  records_received: number;
  records_inserted: number;
  records_duplicate: number;
  status: string;
}

export interface BioTimeRelayStatus {
  agent_online: boolean;
  agent_host: string | null;
  last_heartbeat_at_utc: string | null;
  last_sync_at_utc: string | null;
  default_since_date: string;
  sync_interval_seconds: number;
  pending_request: {
    id: string;
    status: 'pending' | 'completed';
    since_date: string;
    is_full_backfill?: boolean;
    requested_at_utc: string;
    requested_by: string;
    completed_at_utc: string | null;
    summary: {
      received?: number;
      inserted?: number;
      duplicates?: number;
      days_processed?: number;
      unmapped_pins?: string[];
    } | null;
  } | null;
  last_sync_summary: {
    received?: number;
    inserted?: number;
    duplicates?: number;
    days_processed?: number;
    unmapped_pins?: string[];
  } | null;
}

export interface BiometricDeviceItem {
  id: number;
  device_sn: string;
  device_name: string;
  location: string | null;
  last_heartbeat_at: string | null;
  is_active: boolean;
}

export interface LeaveTypeItem {
  id: number;
  code: string;
  name: string;
  is_paid: boolean;
  requires_attachment: boolean;
}

export interface LeavePolicyItem {
  id: number;
  leave_type_id: number;
  employment_type: string;
  annual_entitlement_days: string;
  accrual_method: 'upfront' | 'monthly' | 'none';
  max_carry_forward_days: string;
  allow_encashment: boolean;
  exclude_weekly_offs: boolean;
  exclude_holidays: boolean;
  leave_type?: LeaveTypeItem;
}

export interface LeaveBalanceRow {
  employee_id: number;
  employee_code: string;
  full_name: string;
  department: string | null;
  balances: Array<{
    leave_type_id: number;
    code: string;
    name: string;
    is_paid: boolean;
    entitled_days: string;
    consumed_days: string;
    remaining_days: string;
  }>;
}

export interface LeaveApplicationItem {
  id: number;
  employee_id: number;
  leave_type_id: number;
  start_date: string;
  end_date: string;
  total_days: string;
  reason: string;
  status: 'pending' | 'approved' | 'rejected' | 'cancelled';
  rejection_reason: string | null;
  employee?: { id: number; employee_code: string; full_name: string };
  leave_type?: LeaveTypeItem;
}

export interface PayrollPolicyItem {
  id: number;
  name: string;
  daily_rate_basis: string;
  fixed_days_divisor: string;
  overtime_base: string;
  overtime_monthly_hours: string;
  overtime_rate_multiplier: string;
  unpaid_leave_deduction_basis: string;
  absent_deduction_basis: string;
  prorate_mid_month: boolean;
  is_confirmed_by_client: boolean;
}

export interface PayrollRecordLineItem {
  id: number;
  line_type: 'earning' | 'deduction';
  code: string;
  label: string;
  amount: string;
}

export interface PayrollAdjustmentItem {
  id: number;
  employee_id: number;
  period_year: number;
  period_month: number;
  adjustment_type: 'earning' | 'deduction';
  title: string;
  amount: string;
  status: 'pending' | 'approved' | 'applied' | 'cancelled';
  notes: string | null;
  employee?: { id: number; employee_code: string; full_name: string };
  created_by?: { id: number; username: string; name: string } | null;
  approved_by?: { id: number; username: string; name: string } | null;
}

export interface PayrollRecordItem {
  id: number;
  employee_id: number;
  employee_code_snap: string;
  employee_name_snap: string;
  department_name_snap: string;
  designation_name_snap: string;
  bank_name_snap?: string | null;
  iban_snap?: string | null;
  paid_days?: string;
  unpaid_leave_days?: string;
  absent_days?: string;
  overtime_minutes?: number;
  basic_salary: string;
  total_allowances: string;
  gross_salary: string;
  overtime_amount: string;
  bonus_amount: string;
  incentive_amount: string;
  other_earnings?: string;
  total_earnings: string;
  total_deductions: string;
  net_salary: string;
  calculation_meta_json?: {
    pending_ot_count?: number;
    unsynced_attendance_ot_count?: number;
  } | null;
  lines?: PayrollRecordLineItem[];
  payroll_run?: { id: number; period_year: number; period_month: number; status: string };
}

export interface PayrollRunItem {
  id: number;
  period_year: number;
  period_month: number;
  cutoff_date: string;
  run_type: string;
  status: 'draft' | 'calculated' | 'reviewed' | 'approved' | 'finalized';
  total_gross: string;
  total_earnings: string;
  total_deductions: string;
  total_net: string;
  records_count?: number;
  policy?: PayrollPolicyItem;
  records?: PayrollRecordItem[];
}

export interface SalesIncentiveRuleItem {
  id: number;
  name: string;
  calculation_basis: string;
  config_json: Record<string, unknown>;
  effective_from: string;
}

export interface SalesIncentiveRecordItem {
  id: number;
  employee_id: number;
  period_year: number;
  period_month: number;
  eligible_amount: string;
  calculated_incentive: string;
  approved_incentive: string | null;
  status: 'draft' | 'recommended' | 'verified' | 'approved' | 'paid' | 'rejected';
  employee?: { id: number; employee_code: string; full_name: string };
  rule?: { id: number; name: string; calculation_basis: string };
}

export interface LoanItem {
  id: number;
  employee_id: number;
  request_type: 'loan' | 'salary_advance';
  requested_amount: string;
  approved_amount: string | null;
  repayment_months: number;
  outstanding_balance: string;
  reason: string;
  status: string;
  employee?: { id: number; employee_code: string; full_name: string };
  schedules?: Array<{
    id: number;
    instalment_number: number;
    due_year: number;
    due_month: number;
    scheduled_amount: string;
    status: string;
  }>;
}

export interface ResignationItem {
  id: number;
  employee_id: number;
  exit_type: 'resignation' | 'termination';
  submitted_date: string;
  last_working_day: string;
  reason: string;
  status: string;
  employee?: { id: number; employee_code: string; full_name: string };
  asset_clearances?: Array<{
    id: number;
    asset_name: string;
    status: string;
    deduction_amount: string;
  }>;
  final_settlement?: {
    id: number;
    service_years: string;
    gratuity_amount: string;
    leave_encashment_amount: string;
    loan_deduction_amount: string;
    net_settlement_amount: string;
    status: string;
  } | null;
}

export interface OvertimeRecordItem {
  id: number;
  employee_id: number;
  work_date: string;
  approved_minutes: number;
  rate_multiplier: string | null;
  source: string;
  status: 'pending' | 'approved' | 'rejected' | 'paid';
  notes: string | null;
  employee?: { id: number; employee_code: string; full_name: string };
}

export interface BonusItem {
  id: number;
  employee_id: number;
  period_year: number;
  period_month: number;
  title: string;
  amount: string;
  status: 'pending' | 'approved' | 'paid' | 'cancelled';
  notes: string | null;
  employee?: { id: number; employee_code: string; full_name: string };
}

export interface SalesTargetItem {
  id: number;
  employee_id: number;
  period_year: number;
  period_month: number;
  target_amount: string;
  invoiced_amount: string;
  collected_amount: string;
  milestone_bonus_amount: string;
  employee?: { id: number; employee_code: string; full_name: string };
}

export interface EosPolicyItem {
  id: number;
  name: string;
  min_service_years: string;
  first_tier_years: string;
  first_tier_days_per_year: string;
  subsequent_days_per_year: string;
  daily_divisor: string;
  is_confirmed_by_client: boolean;
}

export interface DocumentExpiryAlertItem {
  id: number;
  employee_id: number;
  source: 'profile' | 'document_vault';
  item_type: string;
  reference: string | null;
  expiry_date: string;
  threshold_days: number;
  days_remaining: number;
  status: 'unread' | 'acknowledged';
  notified_at: string | null;
  employee?: {
    id: number;
    employee_code: string;
    full_name: string;
    department?: { id: number; name: string } | null;
  };
  acknowledged_by?: { id: number; username: string; name: string } | null;
}

export interface JobOpeningItem {
  id: number;
  code: string;
  title: string;
  department_id: number;
  designation_id: number | null;
  employment_type: string;
  headcount: number;
  status: 'open' | 'on_hold' | 'closed';
  description: string | null;
  candidates_count?: number;
  department?: { id: number; code: string; name: string };
  designation?: { id: number; title: string } | null;
}

export interface JobCandidateItem {
  id: number;
  job_opening_id: number;
  full_name: string;
  email: string | null;
  phone: string | null;
  nationality: string | null;
  current_company: string | null;
  expected_salary_aed: string | null;
  stage: 'applied' | 'screening' | 'interview' | 'offer' | 'hired' | 'rejected';
  interview_notes: string | null;
  hired_employee_id: number | null;
  applied_date: string;
  opening?: { id: number; code: string; title: string; department?: { id: number; name: string } };
  hired_employee?: { id: number; employee_code: string; full_name: string } | null;
}

export interface AppraisalCycleItem {
  id: number;
  name: string;
  period_start: string;
  period_end: string;
  status: 'draft' | 'active' | 'closed';
  appraisals_count?: number;
}

export interface PerformanceAppraisalItem {
  id: number;
  cycle_id: number;
  employee_id: number;
  reviewer_user_id: number | null;
  self_rating: number | null;
  manager_rating: number | null;
  overall_score: string | null;
  goals_summary: string | null;
  self_comments: string | null;
  manager_feedback: string | null;
  status: 'pending_self' | 'pending_review' | 'completed';
  submitted_at: string | null;
  completed_at: string | null;
  cycle?: AppraisalCycleItem;
  employee?: {
    id: number;
    employee_code: string;
    full_name: string;
    reporting_manager_id: number | null;
    department?: { id: number; name: string };
  };
  reviewer?: { id: number; username: string; name: string } | null;
}
