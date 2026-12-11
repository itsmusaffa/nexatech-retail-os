<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_owner();
$pdo=db();
$branch=current_branch($pdo);
$branchId=(int)$branch['id'];
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $action=(string)($_POST['action']??'');
    $admin=admin_user();
    try {
        if ($action==='save_employee') {
            $adminId=max(0,(int)($_POST['admin_id']??0));
            $title=trim((string)($_POST['job_title']??''));
            $basis=(string)($_POST['salary_basis']??'monthly');
            $salary=amount_value($_POST['base_salary']??'0');
            $hire=trim((string)($_POST['hire_date']??''));
            $notes=trim((string)($_POST['notes']??''));
            if ($adminId<1 || $title==='' || strlen($title)>120 || !in_array($basis,['monthly','daily','hourly','per_shift','contract'],true) || $salary===null || ($hire!==''&&!valid_date($hire)) || strlen($notes)>3000) { throw new RuntimeException('Review the staff member, role, salary basis, base salary, hire date, and note lengths.'); }
            $pdo->beginTransaction();
            $staffStmt=$pdo->prepare("SELECT id,full_name,branch_id FROM admins WHERE id=? AND role='staff' AND is_active=1 LIMIT 1 FOR UPDATE");
            $staffStmt->execute([$adminId]);
            $staff=$staffStmt->fetch();
            if (!$staff || (int)$staff['branch_id']!==$branchId) { throw new RuntimeException('Choose an active staff account assigned to the selected branch.'); }
            $upsert=$pdo->prepare('INSERT INTO employee_profiles (admin_id,branch_id,job_title,salary_basis,base_salary,hire_date,is_active,notes) VALUES (?,?,?,?,?,?,1,?) ON DUPLICATE KEY UPDATE branch_id=VALUES(branch_id),job_title=VALUES(job_title),salary_basis=VALUES(salary_basis),base_salary=VALUES(base_salary),hire_date=VALUES(hire_date),is_active=1,notes=VALUES(notes)');
            $upsert->execute([$adminId,$branchId,$title,$basis,$salary,$hire!==''?$hire:null,$notes?:null]);
            $profileId=(int)$pdo->lastInsertId();
            if ($profileId<1) { $idStmt=$pdo->prepare('SELECT id FROM employee_profiles WHERE admin_id=?'); $idStmt->execute([$adminId]); $profileId=(int)$idStmt->fetchColumn(); }
            audit('employee_profile_saved','employee_profile',$profileId,'Saved HR profile for ' . $staff['full_name'] . ' at ' . $branch['name'] . '.');
            $pdo->commit();
            flash_add('success','Employee profile saved.');
            redirect('/admin/attendance.php');
        } elseif ($action==='save_attendance') {
            $employeeId=max(0,(int)($_POST['employee_id']??0));
            $date=trim((string)($_POST['attendance_date']??date('Y-m-d')));
            $status=(string)($_POST['status']??'present');
            $checkIn=trim((string)($_POST['check_in']??''));
            $checkOut=trim((string)($_POST['check_out']??''));
            $note=trim((string)($_POST['note']??''));
            $allowed=['present','half_day','absent','leave','holiday','remote'];
            $timePattern='/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';
            if ($employeeId<1 || !valid_date($date) || !in_array($status,$allowed,true) || ($checkIn!==''&&!preg_match($timePattern,$checkIn)) || ($checkOut!==''&&!preg_match($timePattern,$checkOut)) || ($checkIn!==''&&$checkOut!==''&&$checkOut<=$checkIn) || strlen($note)>500) { throw new RuntimeException('Choose an active employee and a valid attendance date, status, time, and note.'); }
            $pdo->beginTransaction();
            $employeeStmt=$pdo->prepare('SELECT id,admin_id FROM employee_profiles WHERE id=? AND branch_id=? AND is_active=1 LIMIT 1 FOR UPDATE');
            $employeeStmt->execute([$employeeId,$branchId]);
            $employee=$employeeStmt->fetch();
            if (!$employee) { throw new RuntimeException('That employee profile is inactive or belongs to another branch.'); }
            $save=$pdo->prepare('INSERT INTO attendance_records (employee_id,branch_id,attendance_date,status,check_in,check_out,note,recorded_by) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE branch_id=VALUES(branch_id),status=VALUES(status),check_in=VALUES(check_in),check_out=VALUES(check_out),note=VALUES(note),recorded_by=VALUES(recorded_by)');
            $save->execute([$employeeId,$branchId,$date,$status,$checkIn!==''?$checkIn.':00':null,$checkOut!==''?$checkOut.':00':null,$note?:null,(int)$admin['id']]);
            $recordId=(int)$pdo->lastInsertId();
            audit('attendance_recorded','attendance',$recordId,'Attendance ' . $status . ' entered for employee profile ' . $employeeId . ' on ' . $date . '.');
            $pdo->commit();
            flash_add('success','Attendance record saved.');
            redirect('/admin/attendance.php?date=' . rawurlencode($date));
        } elseif ($action==='create_leave') {
            $employeeId=max(0,(int)($_POST['employee_id']??0));
            $type=trim((string)($_POST['leave_type']??''));
            $start=trim((string)($_POST['start_date']??''));
            $end=trim((string)($_POST['end_date']??''));
            $days=amount_value($_POST['days']??'');
            $note=trim((string)($_POST['note']??''));
            if ($employeeId<1 || $type==='' || strlen($type)>60 || !valid_date($start) || !valid_date($end) || $start>$end || $days===null || $days<0.5 || $days>365 || strlen($note)>1000) { throw new RuntimeException('Enter a valid leave type, employee, date range, days, and note.'); }
            $pdo->beginTransaction();
            $employeeStmt=$pdo->prepare('SELECT id FROM employee_profiles WHERE id=? AND branch_id=? AND is_active=1 LIMIT 1 FOR UPDATE');
            $employeeStmt->execute([$employeeId,$branchId]);
            if (!$employeeStmt->fetchColumn()) { throw new RuntimeException('Choose an active employee assigned to this branch.'); }
            $insert=$pdo->prepare("INSERT INTO leave_records (employee_id,branch_id,leave_type,start_date,end_date,days,status,note,recorded_by) VALUES (?,?,?,?,?,?, 'pending',?,?)");
            $insert->execute([$employeeId,$branchId,$type,$start,$end,$days,$note?:null,(int)$admin['id']]);
            $leaveId=(int)$pdo->lastInsertId();
            audit('leave_record_submitted','leave_record',$leaveId,'Leave ' . $type . ' submitted for employee ' . $employeeId . ' from ' . $start . ' to ' . $end . '.');
            $pdo->commit();
            flash_add('success','Leave record submitted for admin approval.');
            redirect('/admin/attendance.php');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error=($exception instanceof RuntimeException&&!($exception instanceof PDOException))?$exception->getMessage():'The HR record could not be saved. Check that the employee is assigned to this branch.';
    }
}
$date=trim((string)($_GET['date']??date('Y-m-d'))); if (!valid_date($date)) {$date=date('Y-m-d');}
$editEmployeeId=max(0,(int)($_GET['employee_id']??0));
$eligibleStaff=db_all("SELECT a.id,a.full_name,a.email,ep.id AS profile_id FROM admins a LEFT JOIN employee_profiles ep ON ep.admin_id=a.id WHERE a.role='staff' AND a.is_active=1 AND a.branch_id=? AND (ep.id IS NULL OR ep.id=?) ORDER BY a.full_name",[$branchId,$editEmployeeId]);
$employeeToEdit=null;
if ($editEmployeeId>0) { $editRows=db_all('SELECT ep.*,a.full_name,a.email FROM employee_profiles ep JOIN admins a ON a.id=ep.admin_id WHERE ep.id=? AND ep.branch_id=? AND ep.is_active=1 AND a.role=? AND a.is_active=1',[$editEmployeeId,$branchId,'staff']); $employeeToEdit=$editRows[0]??null; }
$employees=db_all("SELECT ep.*,a.full_name,a.email FROM employee_profiles ep JOIN admins a ON a.id=ep.admin_id WHERE ep.branch_id=? AND ep.is_active=1 AND a.is_active=1 ORDER BY a.full_name",[$branchId]);
$attendanceStmt=$pdo->prepare('SELECT ar.*,ep.admin_id,a.full_name FROM attendance_records ar JOIN employee_profiles ep ON ep.id=ar.employee_id JOIN admins a ON a.id=ep.admin_id WHERE ar.branch_id=? AND ar.attendance_date=? ORDER BY a.full_name');
$attendanceStmt->execute([$branchId,$date]); $attendanceRows=$attendanceStmt->fetchAll();
$leaveRows=db_all('SELECT lr.*,a.full_name FROM leave_records lr JOIN employee_profiles ep ON ep.id=lr.employee_id JOIN admins a ON a.id=ep.admin_id WHERE lr.branch_id=? ORDER BY lr.created_at DESC,lr.id DESC LIMIT 40',[$branchId]);
$month=date('Y-m',strtotime($date));
$monthlySummary=db_all('SELECT ar.status,COUNT(*) AS records FROM attendance_records ar JOIN employee_profiles ep ON ep.id=ar.employee_id WHERE ar.branch_id=? AND ar.attendance_date>=? AND ar.attendance_date<? GROUP BY ar.status ORDER BY ar.status',[$branchId,$month.'-01',date('Y-m-d',strtotime($month.'-01 +1 month'))]);
$admin_page_title='People, attendance & leave';
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">People operations · <?= e($branch['name']) ?></span><h1>People, present and supported.</h1><p>Admin-managed employee profiles, branch attendance, leave records, and salary structures. Staff do not access HR or payroll self-service.</p></div><a class="button button-outline" href="<?= e(url('/admin/payroll.php')) ?>">Open payroll <span>↗</span></a></div>
<?php if ($error!==''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<section class="hr-summary-grid"><?php foreach ($monthlySummary as $summary): ?><article class="panel"><span class="eyebrow"><?= e(str_replace('_',' ',ucfirst((string)$summary['status']))) ?> · this month</span><strong><?= (int)$summary['records'] ?></strong></article><?php endforeach; ?><article class="panel"><span class="eyebrow">Active employee profiles</span><strong><?= count($employees) ?></strong></article><article class="panel"><span class="eyebrow">Pending leave review</span><strong><?= count(array_filter($leaveRows,static fn($r)=>$r['status']==='pending')) ?></strong></article></section>
<div class="hr-workflow-grid"><section class="panel"><div class="panel-heading"><div><span class="eyebrow">Employee profile &amp; salary basis</span><h2><?= $employeeToEdit?'Update staff profile':'Add a staff profile' ?></h2></div></div><?php if ($eligibleStaff===[]): ?><div class="panel-empty"><?php if ($employees!==[]): ?>All active staff members already have an HR profile. Use Edit below to update an existing profile.<?php else: ?>No active staff accounts are assigned to this branch. Create or assign staff accounts in Settings first.<?php endif; ?></div><?php else: ?><form method="post" class="admin-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_employee"><label>Staff account<select name="admin_id" required><option value="">Select assigned staff</option><?php foreach ($eligibleStaff as $staff): ?><option value="<?= (int)$staff['id'] ?>"<?= $employeeToEdit&&(int)$employeeToEdit['admin_id']===(int)$staff['id']?' selected':'' ?>><?= e($staff['full_name']) ?> · <?= e($staff['email']) ?><?= $staff['profile_id']?' · Profile exists':'' ?></option><?php endforeach; ?></select></label><div class="form-grid-2"><label>Job title<input name="job_title" maxlength="120" required placeholder="e.g. Sales associate" value="<?= e($employeeToEdit['job_title']??'') ?>"></label><label>Salary basis<select name="salary_basis"><?php foreach (['monthly'=>'Monthly','daily'=>'Daily','hourly'=>'Hourly','per_shift'=>'Per shift','contract'=>'Contract'] as $basisKey=>$basisLabel): ?><option value="<?= e($basisKey) ?>"<?= ($employeeToEdit['salary_basis']??'monthly')===$basisKey?' selected':'' ?>><?= e($basisLabel) ?></option><?php endforeach; ?></select></label></div><div class="form-grid-2"><label>Base rate / salary<input type="number" name="base_salary" min="0" step="0.01" value="<?= e($employeeToEdit['base_salary']??'0') ?>" required></label><label>Hire date<input type="date" name="hire_date" value="<?= e($employeeToEdit['hire_date']??'') ?>"></label></div><label>HR note<textarea name="notes" rows="2" maxlength="3000"><?= e($employeeToEdit['notes']??'') ?></textarea></label><button class="button button-primary" type="submit"><?= $employeeToEdit?'Update':'Save' ?> employee profile</button><?php if ($employeeToEdit): ?><a class="text-link" href="<?= e(url('/admin/attendance.php')) ?>">Cancel edit ↗</a><?php endif; ?></form><?php endif; ?><div class="employee-profile-list"><?php foreach ($employees as $employee): ?><article><div><strong><?= e($employee['full_name']) ?></strong><small><?= e($employee['job_title']) ?> · <?= e(ucwords(str_replace('_',' ',$employee['salary_basis']))) ?> · <?= $employee['hire_date']?e(date('d M Y',strtotime((string)$employee['hire_date']))):'Hire date not set' ?></small></div><b><?= money($employee['base_salary']) ?></b><a class="text-link" href="<?= e(url('/admin/attendance.php?employee_id='.(int)$employee['id'])) ?>">Edit ↗</a></article><?php endforeach; ?></div></section>
<section class="panel"><div class="panel-heading"><div><span class="eyebrow">Daily attendance</span><h2><?= e(date('l, d M Y',strtotime($date))) ?></h2></div><form method="get" class="hr-date-filter"><input type="date" name="date" value="<?= e($date) ?>"><button class="button button-outline button-sm" type="submit">View</button></form></div><?php if ($employees===[]): ?><div class="panel-empty">Create employee profiles to start recording attendance.</div><?php else: ?><div class="attendance-list"><?php foreach ($employees as $employee): $existingRow=null; foreach ($attendanceRows as $ar) { if ((int)$ar['employee_id']===(int)$employee['id']) {$existingRow=$ar;break;} } ?><form method="post" class="attendance-row"><?= csrf_field() ?><input type="hidden" name="action" value="save_attendance"><input type="hidden" name="employee_id" value="<?= (int)$employee['id'] ?>"><input type="hidden" name="attendance_date" value="<?= e($date) ?>"><strong><?= e($employee['full_name']) ?><small><?= e($employee['job_title']) ?></small></strong><select name="status" aria-label="Attendance status for <?= e($employee['full_name']) ?>"><option value="present"<?= ($existingRow['status']??'present')==='present'?' selected':'' ?>>Present</option><option value="half_day"<?= ($existingRow['status']??'')==='half_day'?' selected':'' ?>>Half day</option><option value="absent"<?= ($existingRow['status']??'')==='absent'?' selected':'' ?>>Absent</option><option value="leave"<?= ($existingRow['status']??'')==='leave'?' selected':'' ?>>Leave</option><option value="holiday"<?= ($existingRow['status']??'')==='holiday'?' selected':'' ?>>Holiday</option><option value="remote"<?= ($existingRow['status']??'')==='remote'?' selected':'' ?>>Remote</option></select><input type="time" name="check_in" value="<?= e(isset($existingRow['check_in'])?substr((string)$existingRow['check_in'],0,5):'') ?>" aria-label="Check-in time"><input type="time" name="check_out" value="<?= e(isset($existingRow['check_out'])?substr((string)$existingRow['check_out'],0,5):'') ?>" aria-label="Check-out time"><input name="note" maxlength="500" value="<?= e($existingRow['note']??'') ?>" placeholder="Note"><button class="button button-outline button-sm" type="submit">Save</button></form><?php endforeach; ?></div><?php endif; ?></section></div>
<div class="hr-workflow-grid"><section class="panel"><div class="panel-heading"><div><span class="eyebrow">Leave register</span><h2>Create a leave record</h2><p>Records are admin-entered and routed to the approval queue.</p></div></div><?php if ($employees===[]): ?><div class="panel-empty">Create an employee profile first.</div><?php else: ?><form method="post" class="admin-form"><?= csrf_field() ?><input type="hidden" name="action" value="create_leave"><label>Employee<select name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= (int)$employee['id'] ?>"><?= e($employee['full_name']) ?></option><?php endforeach; ?></select></label><div class="form-grid-2"><label>Leave type<input name="leave_type" maxlength="60" required placeholder="Annual, sick, personal…"></label><label>Requested days<input type="number" name="days" min="0.5" max="365" step="0.5" required></label></div><div class="form-grid-2"><label>Start date<input type="date" name="start_date" required></label><label>End date<input type="date" name="end_date" required></label></div><label>Note<textarea name="note" maxlength="1000" rows="2"></textarea></label><button class="button button-primary" type="submit">Submit leave for approval</button></form><?php endif; ?></section>
<section class="panel"><div class="panel-heading"><div><span class="eyebrow">Recent leave records</span><h2>Leave &amp; approvals</h2></div><a class="text-link" href="<?= e(url('/admin/approvals.php')) ?>">Review queue ↗</a></div><div class="leave-record-list"><?php foreach ($leaveRows as $leave): ?><article><div><strong><?= e($leave['full_name']) ?> · <?= e($leave['leave_type']) ?></strong><small><?= e(date('d M Y',strtotime((string)$leave['start_date']))) ?> – <?= e(date('d M Y',strtotime((string)$leave['end_date']))) ?> · <?= e(number_format((float)$leave['days'],1)) ?> days</small><?php if ($leave['note']): ?><small><?= e($leave['note']) ?></small><?php endif; ?><?php if ($leave['review_note']): ?><small>Review: <?= e($leave['review_note']) ?></small><?php endif; ?></div><span class="status-chip <?= $leave['status']==='approved'?'status-success':($leave['status']==='pending'?'status-warning':'status-muted') ?>"><?= e(ucfirst((string)$leave['status'])) ?></span></article><?php endforeach; ?><?php if ($leaveRows===[]): ?><div class="panel-empty">No leave records for this branch yet.</div><?php endif; ?></div></section></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
