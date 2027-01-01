<?php

use App\Http\Controllers\AdmissionController;
use App\Http\Controllers\Admin\EmailSecuritySettingsController;
use App\Http\Controllers\AnesthesiaTypeController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ClinicalDropdownOptionController;
use App\Http\Controllers\ClinicalStaffController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatabaseBackupController;
use App\Http\Controllers\DocumentApprovalController;
use App\Http\Controllers\DocumentPackController;
use App\Http\Controllers\DownloadsController;
use App\Http\Controllers\FollowUpScheduleController;
use App\Http\Controllers\ForgotPasswordController;
use App\Http\Controllers\PasswordSettingsController;
use App\Http\Controllers\PersonalTaskController;
use App\Http\Controllers\ProcedureTemplateController;
use App\Http\Controllers\RecruitmentController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StaffAttendanceController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WhatsappController;
use App\Http\Controllers\WhatsappTemplateController;
use Illuminate\Support\Facades\Route;

// Granular UI Click & Interaction Telemetry (Guest + Authenticated)
Route::post('/audit-logs/events', [AuditLogController::class, 'storeEvents'])
    ->middleware('throttle:audit-events')
    ->name('audit.events.store');

// Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/forgot-password', [AuthController::class, 'showLoginForm'])->name('password.request');
    Route::post('/forgot-password/send-otp', [ForgotPasswordController::class, 'sendOtp'])
        ->middleware('throttle:forgot-password-otp')
        ->name('password.forgot.send-otp');
    Route::post('/forgot-password/reset', [ForgotPasswordController::class, 'reset'])
        ->middleware('throttle:forgot-password-otp')
        ->name('password.forgot.reset');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Dashboard & Search
    Route::get('/', [DashboardController::class, 'index']);
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');
    Route::get('/dashboard/directory', [DashboardController::class, 'directory'])->name('dashboard.directory');

    // Admissions & Clinical Entry (5-Stage Workflow)
    Route::get('/admissions', [AdmissionController::class, 'index'])->name('admissions.index');
    Route::get('/admissions/directory', [AdmissionController::class, 'directory'])->name('admissions.directory');
    Route::get('/admissions/create', [AdmissionController::class, 'create'])->name('admissions.create');
    Route::get('/admissions/export/clinical-exam', [AdmissionController::class, 'exportClinicalExam'])->name('admissions.export.clinical-exam');
    Route::get('/admissions/export/operative-notes', [AdmissionController::class, 'exportOperativeNotes'])->name('admissions.export.operative-notes');
    Route::post('/admissions', [AdmissionController::class, 'store'])->name('admissions.store');
    Route::post('/admissions/quick-staff', [ClinicalStaffController::class, 'quickStore'])->name('admissions.quick-staff');
    Route::post('/admissions/quick-anesthesia', [AnesthesiaTypeController::class, 'quickStore'])->name('admissions.quick-anesthesia');
    Route::post('/admissions/quick-dropdown-option', [ClinicalDropdownOptionController::class, 'quickStore'])->name('admissions.quick-dropdown-option');
    Route::get('/admissions/{admission}', [AdmissionController::class, 'show'])->name('admissions.show');
    Route::get('/admissions/{admission}/edit', [AdmissionController::class, 'edit'])->name('admissions.edit');
    Route::get('/admissions/{admission}/admission', [AdmissionController::class, 'edit'])->name('admissions.admission');
    Route::put('/admissions/{admission}', [AdmissionController::class, 'update'])->name('admissions.update');
    Route::post('/admissions/{admission}/revision', [AdmissionController::class, 'createRevision'])->name('admissions.revision');

    // Stage 2: Clinical Assessment (Clinical History & Examination)
    Route::get('/admissions/{admission}/clinical', [AdmissionController::class, 'editClinical'])->name('admissions.clinical');
    Route::put('/admissions/{admission}/clinical', [AdmissionController::class, 'updateClinical'])->name('admissions.clinical.update');

    // Stage 3: Test Reports
    Route::get('/admissions/{admission}/test-reports', [AdmissionController::class, 'editTestReports'])->name('admissions.test-reports');
    Route::put('/admissions/{admission}/test-reports', [AdmissionController::class, 'updateTestReports'])->name('admissions.test-reports.update');

    // Stage 4: Labour / LSCS / Surgery
    Route::get('/admissions/{admission}/surgery', [AdmissionController::class, 'editSurgery'])->name('admissions.surgery');
    Route::put('/admissions/{admission}/surgery', [AdmissionController::class, 'updateSurgery'])->name('admissions.surgery.update');

    // Stage 5: Discharge
    Route::get('/admissions/{admission}/discharge', [AdmissionController::class, 'editDischarge'])->name('admissions.discharge');
    Route::put('/admissions/{admission}/discharge', [AdmissionController::class, 'updateDischarge'])->name('admissions.discharge.update');

    // Document Review, Approval & PDF Generation
    Route::get('/admissions/{admission}/documents/preview', [DocumentPackController::class, 'preview'])->name('documents.preview');
    Route::get('/documents/{admission}/preview', [DocumentPackController::class, 'preview']);
    Route::get('/admissions/{admission}/documents/preview-data', [DocumentPackController::class, 'modalData'])->name('documents.preview-data');
    Route::get('/documents/{admission}/preview-data', [DocumentPackController::class, 'modalData']);
    Route::post('/admissions/{admission}/documents/submit-review', [DocumentApprovalController::class, 'submitForReview'])->name('documents.submit-review');
    Route::post('/admissions/{admission}/documents/approve', [DocumentApprovalController::class, 'approve'])->name('documents.approve');
    Route::post('/admissions/{admission}/documents/return', [DocumentApprovalController::class, 'returnForCorrection'])->name('documents.return');
    Route::match(['get', 'post'], '/admissions/{admission}/documents/pdf/{type?}', [DocumentPackController::class, 'pdf'])->name('documents.pdf');
    Route::match(['get', 'post'], '/documents/{admission}/pdf/{type?}', [DocumentPackController::class, 'pdf']);
    Route::get('/admissions/{admission}/history', [DocumentPackController::class, 'history'])->name('documents.history');
    Route::get('/documents/{admission}/history', [DocumentPackController::class, 'history']);

    // Follow-Up Schedule Calendar, One-Day & Doctor-Wise Weekly Exports
    Route::get('/schedule-calendar', [FollowUpScheduleController::class, 'index'])->name('schedules.calendar');
    Route::get('/schedule-calendar/weekly-export', [FollowUpScheduleController::class, 'weeklyExport'])->name('schedules.weekly-export');
    Route::get('/schedule-calendar/daily-export', [FollowUpScheduleController::class, 'dailyExport'])->name('schedules.daily-export');

    // Clinical Reports
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/complete', [ReportController::class, 'complete'])->name('reports.complete');
    Route::get('/reports/day', [ReportController::class, 'day'])->name('reports.day');
    Route::get('/reports/inpatient', [ReportController::class, 'inpatient'])->name('reports.inpatient');
    Route::get('/reports/discharge', [ReportController::class, 'discharge'])->name('reports.discharge');
    Route::get('/reports/mrd', [ReportController::class, 'mrd'])->name('reports.mrd');
    Route::get('/reports/birth', [ReportController::class, 'birth'])->name('reports.birth');
    Route::get('/reports/delivery', [ReportController::class, 'delivery'])->name('reports.delivery');
    Route::get('/reports/family-welfare', [ReportController::class, 'familyWelfare'])->name('reports.family-welfare');
    Route::put('/reports/family-welfare', [ReportController::class, 'saveFamilyWelfare'])->name('reports.family-welfare.save');
    Route::get('/reports/surgery', [ReportController::class, 'surgery'])->name('reports.surgery');
    Route::get('/reports/medical', [ReportController::class, 'medical'])->name('reports.medical');
    Route::get('/reports/month-wise', [ReportController::class, 'monthWise'])->name('reports.month-wise');

    // Audit Logs (Admins & Auditors)
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit.index');

    // Data Downloads Hub (Admins & Auditors)
    Route::get('/downloads', [DownloadsController::class, 'index'])->name('downloads.index');

    // Clinical Staff & Doctors Management (Admins)
    Route::get('/clinical-staff', [ClinicalStaffController::class, 'index'])->name('clinical-staff.index');
    Route::put('/clinical-staff/workflow-priorities', [ClinicalStaffController::class, 'updateWorkflowPriorities'])->name('clinical-staff.workflow-priorities.update');
    Route::post('/clinical-staff', [ClinicalStaffController::class, 'store'])->name('clinical-staff.store');
    Route::put('/clinical-staff/{clinicalStaff}', [ClinicalStaffController::class, 'update'])->name('clinical-staff.update');
    Route::delete('/clinical-staff/{clinicalStaff}', [ClinicalStaffController::class, 'destroy'])->name('clinical-staff.destroy');
    Route::patch('/clinical-staff/{clinicalStaff}/toggle', [ClinicalStaffController::class, 'toggleActive'])->name('clinical-staff.toggle');

    // Anesthesia Types Management (Admins)
    Route::get('/anesthesia-types', [AnesthesiaTypeController::class, 'index'])->name('anesthesia-types.index');
    Route::post('/anesthesia-types', [AnesthesiaTypeController::class, 'store'])->name('anesthesia-types.store');
    Route::put('/anesthesia-types/{anesthesiaType}', [AnesthesiaTypeController::class, 'update'])->name('anesthesia-types.update');
    Route::delete('/anesthesia-types/{anesthesiaType}', [AnesthesiaTypeController::class, 'destroy'])->name('anesthesia-types.destroy');
    Route::patch('/anesthesia-types/{anesthesiaType}/toggle', [AnesthesiaTypeController::class, 'toggleActive'])->name('anesthesia-types.toggle');

    // Templates Management (Admins)
    Route::get('/templates', [TemplateController::class, 'index'])->name('templates.index');
    Route::put('/templates/{template}', [TemplateController::class, 'update'])->name('templates.update');

    // Procedure Templates & Surgery Names Management (Admins)
    Route::get('/procedure-templates', [ProcedureTemplateController::class, 'index'])->name('procedure-templates.index');
    Route::post('/procedure-templates', [ProcedureTemplateController::class, 'store'])->name('procedure-templates.store');
    Route::put('/procedure-templates/{procedureTemplate}', [ProcedureTemplateController::class, 'update'])->name('procedure-templates.update');
    Route::delete('/procedure-templates/{procedureTemplate}', [ProcedureTemplateController::class, 'destroy'])->name('procedure-templates.destroy');
    Route::patch('/procedure-templates/{procedureTemplate}/toggle', [ProcedureTemplateController::class, 'toggleActive'])->name('procedure-templates.toggle');

    // WhatsApp Templates Management (Admins)
    Route::get('/whatsapp-templates', [WhatsappTemplateController::class, 'index'])->name('whatsapp-templates.index');
    Route::post('/whatsapp-templates', [WhatsappTemplateController::class, 'store'])->name('whatsapp-templates.store');
    Route::put('/whatsapp-templates/{whatsappTemplate}', [WhatsappTemplateController::class, 'update'])->name('whatsapp-templates.update');
    Route::delete('/whatsapp-templates/{whatsappTemplate}', [WhatsappTemplateController::class, 'destroy'])->name('whatsapp-templates.destroy');
    Route::patch('/whatsapp-templates/{whatsappTemplate}/toggle', [WhatsappTemplateController::class, 'toggleActive'])->name('whatsapp-templates.toggle');

    // User Management (Admins)
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::patch('/users/{user}/toggle', [UserController::class, 'toggleActive'])->name('users.toggle');
    Route::patch('/users/{user}/toggle-password-permission', [UserController::class, 'togglePasswordPermission'])
        ->name('users.toggle-password-permission');

    // Administrator Email Credentials & Password Security Settings
    Route::get('/admin/email-security', [EmailSecuritySettingsController::class, 'index'])
        ->name('admin.email-security.index');
    Route::put('/admin/email-security', [EmailSecuritySettingsController::class, 'update'])
        ->name('admin.email-security.update');
    Route::post('/admin/email-security/test-email', [EmailSecuritySettingsController::class, 'testEmail'])
        ->middleware('throttle:password-security-action')
        ->name('admin.email-security.test');
    Route::post('/admin/email-security/activate-all-staff', [EmailSecuritySettingsController::class, 'activateAllStaff'])
        ->name('admin.email-security.activate-all');

    // Account Password Change Settings (Email OTP + Session Logout Control)
    Route::get('/settings/password', [PasswordSettingsController::class, 'show'])
        ->name('password.settings');
    Route::post('/settings/password/send-otp', [PasswordSettingsController::class, 'sendOtp'])
        ->middleware('throttle:email-otp-send')
        ->name('password.settings.send-otp');
    Route::post('/settings/password', [PasswordSettingsController::class, 'updatePassword'])
        ->middleware('throttle:password-security-action')
        ->name('password.settings.update');
    Route::post('/settings/password/logout-other-sessions', [PasswordSettingsController::class, 'logoutOtherSessions'])
        ->middleware('throttle:password-security-action')
        ->name('password.settings.logout-other-sessions');
    Route::put('/settings/password/email', [PasswordSettingsController::class, 'updateAdminEmail'])
        ->middleware('throttle:password-security-action')
        ->name('password.settings.update-email');

    // Protected Database Backups, Email Delivery & Restore (Admins)
    Route::get('/backups', [DatabaseBackupController::class, 'index'])->name('backups.index');
    Route::put('/backups/settings', [DatabaseBackupController::class, 'updateSettings'])->name('backups.settings.update');
    Route::post('/backups/run', [DatabaseBackupController::class, 'runNow'])->middleware('throttle:password-security-action')->name('backups.run');
    Route::get('/backups/restore', [DatabaseBackupController::class, 'restorePage'])->name('backups.restore.index');
    Route::post('/backups/restore/upload', [DatabaseBackupController::class, 'restoreFromUpload'])->middleware('throttle:password-security-action')->name('backups.restore.upload');
    Route::post('/backups/{databaseBackup}/email', [DatabaseBackupController::class, 'sendEmail'])->whereNumber('databaseBackup')->middleware('throttle:password-security-action')->name('backups.email');
    Route::get('/backups/{databaseBackup}/download', [DatabaseBackupController::class, 'download'])->whereNumber('databaseBackup')->name('backups.download');
    Route::post('/backups/{databaseBackup}/restore', [DatabaseBackupController::class, 'restoreFromBackup'])->whereNumber('databaseBackup')->middleware('throttle:password-security-action')->name('backups.restore.stored');
    Route::delete('/backups/{databaseBackup}', [DatabaseBackupController::class, 'destroy'])->whereNumber('databaseBackup')->name('backups.destroy');

    // Daily Staff Attendance Register
    Route::get('/attendance', [StaffAttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/attendance/mark', [StaffAttendanceController::class, 'markSingle'])->name('attendance.mark');
    Route::post('/attendance/bulk', [StaffAttendanceController::class, 'markBulk'])->name('attendance.bulk');
    Route::post('/attendance/members', [StaffAttendanceController::class, 'storeMember'])->name('attendance.members.store');
    Route::put('/attendance/members/{member}', [StaffAttendanceController::class, 'updateMember'])->whereNumber('member')->name('attendance.members.update');
    Route::patch('/attendance/members/{member}/toggle', [StaffAttendanceController::class, 'toggleMember'])->whereNumber('member')->name('attendance.members.toggle');
    Route::get('/attendance/export', [StaffAttendanceController::class, 'exportCsv'])->name('attendance.export');

    // Staff Recruitment, Selection, Medical Fitness, Appointment & Onboarding
    Route::get('/recruitment', [RecruitmentController::class, 'index'])->name('recruitment.index');
    Route::get('/recruitment/export', [RecruitmentController::class, 'exportCsv'])->name('recruitment.export');
    Route::get('/recruitment/create', [RecruitmentController::class, 'create'])->name('recruitment.create');
    Route::post('/recruitment', [RecruitmentController::class, 'store'])->name('recruitment.store');
    Route::get('/recruitment/{application}', [RecruitmentController::class, 'show'])->whereNumber('application')->name('recruitment.show');
    Route::put('/recruitment/{application}', [RecruitmentController::class, 'update'])->whereNumber('application')->name('recruitment.update');
    Route::put('/recruitment/{application}/screening', [RecruitmentController::class, 'updateScreening'])->whereNumber('application')->name('recruitment.screening');
    Route::put('/recruitment/{application}/selection', [RecruitmentController::class, 'updateSelection'])->whereNumber('application')->name('recruitment.selection');
    Route::put('/recruitment/{application}/medical-fitness', [RecruitmentController::class, 'updateMedicalFitness'])->whereNumber('application')->name('recruitment.medical-fitness');
    Route::put('/recruitment/{application}/appointment', [RecruitmentController::class, 'updateAppointment'])->whereNumber('application')->name('recruitment.appointment');
    Route::put('/recruitment/{application}/onboarding', [RecruitmentController::class, 'updateOnboarding'])->whereNumber('application')->name('recruitment.onboarding');
    Route::post('/recruitment/{application}/sync-attendance', [RecruitmentController::class, 'syncToAttendance'])->whereNumber('application')->name('recruitment.sync-attendance');
    Route::patch('/recruitment/{application}/status', [RecruitmentController::class, 'updateStatus'])->whereNumber('application')->name('recruitment.status');
    Route::post('/recruitment/{application}/documents', [RecruitmentController::class, 'storeDocument'])->whereNumber('application')->name('recruitment.documents.store');
    Route::get('/recruitment/{application}/documents/{document}', [RecruitmentController::class, 'downloadDocument'])->whereNumber('application')->whereNumber('document')->name('recruitment.documents.download');
    Route::delete('/recruitment/{application}/documents/{document}', [RecruitmentController::class, 'destroyDocument'])->whereNumber('application')->whereNumber('document')->name('recruitment.documents.destroy');
    Route::get('/recruitment/{application}/pdf/{type?}', [RecruitmentController::class, 'pdf'])->whereNumber('application')->name('recruitment.pdf');
    Route::delete('/recruitment/{application}', [RecruitmentController::class, 'destroy'])->whereNumber('application')->name('recruitment.destroy');

    // Personal Task Management (Strictly Scoped per Authenticated User)
    Route::get('/tasks', [PersonalTaskController::class, 'index'])->name('tasks.index');
    Route::post('/tasks', [PersonalTaskController::class, 'store'])->name('tasks.store');
    Route::put('/tasks/{personalTask}', [PersonalTaskController::class, 'update'])->whereNumber('personalTask')->name('tasks.update');
    Route::patch('/tasks/{personalTask}/status', [PersonalTaskController::class, 'toggleStatus'])->whereNumber('personalTask')->name('tasks.status');
    Route::delete('/tasks/{personalTask}', [PersonalTaskController::class, 'destroy'])->whereNumber('personalTask')->name('tasks.destroy');

    // Internal Staff Chat & Private File Sharing
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/chat/unread-count', [ChatController::class, 'unreadCount'])->name('chat.unread-count');
    Route::post('/chat/direct', [ChatController::class, 'startDirect'])->name('chat.direct');
    Route::post('/chat/group', [ChatController::class, 'createGroup'])->name('chat.group');
    Route::get('/chat/{conversation}/messages', [ChatController::class, 'messages'])->whereNumber('conversation')->name('chat.messages');
    Route::post('/chat/{conversation}/messages', [ChatController::class, 'sendMessage'])
        ->whereNumber('conversation')
        ->middleware('throttle:chat-send')
        ->name('chat.messages.store');
    Route::get('/chat/attachments/{attachment}', [ChatController::class, 'downloadAttachment'])
        ->whereNumber('attachment')
        ->name('chat.attachments.download');

    // WhatsApp Web Linked-Device Bridge, In-App Inbox & Send History
    Route::get('/whatsapp', [WhatsappController::class, 'index'])->name('whatsapp.index');
    Route::post('/whatsapp/send', [WhatsappController::class, 'sendDirect'])
        ->middleware('throttle:chat-send')
        ->name('whatsapp.send');
    Route::post('/whatsapp/log', [WhatsappController::class, 'logSend'])->name('whatsapp.log');
    Route::get('/whatsapp/bridge/status', [WhatsappController::class, 'bridgeStatus'])->name('whatsapp.bridge.status');
    Route::post('/whatsapp/bridge/connect', [WhatsappController::class, 'bridgeConnect'])->name('whatsapp.bridge.connect');
    Route::post('/whatsapp/bridge/logout', [WhatsappController::class, 'bridgeLogout'])->name('whatsapp.bridge.logout');
    Route::get('/whatsapp/bridge/chats', [WhatsappController::class, 'bridgeChats'])->name('whatsapp.bridge.chats');
    Route::get('/whatsapp/bridge/groups', [WhatsappController::class, 'bridgeGroups'])->name('whatsapp.bridge.groups');
    Route::get('/whatsapp/bridge/messages', [WhatsappController::class, 'bridgeMessages'])->name('whatsapp.bridge.messages');
    Route::get('/whatsapp/patients', [WhatsappController::class, 'patients'])->name('whatsapp.patients');
    Route::get('/whatsapp/patient-messages', [WhatsappController::class, 'patientMessages'])->name('whatsapp.patient_messages');
    Route::get('/whatsapp/logs/{log}/attachment', [WhatsappController::class, 'downloadLogAttachment'])
        ->whereNumber('log')
        ->name('whatsapp.logs.attachment');
    Route::get('/whatsapp/broadcasts/{broadcast}/attachment', [WhatsappController::class, 'downloadBroadcastAttachment'])
        ->whereNumber('broadcast')
        ->name('whatsapp.broadcasts.attachment');
    Route::match(['get', 'post'], '/whatsapp/broadcast/preview', [WhatsappController::class, 'broadcastPreview'])->name('whatsapp.broadcast.preview');
    Route::post('/whatsapp/broadcast/start', [WhatsappController::class, 'broadcastStart'])->name('whatsapp.broadcast.start');
    Route::post('/whatsapp/broadcast/{broadcast}/next', [WhatsappController::class, 'broadcastNext'])
        ->whereNumber('broadcast')
        ->name('whatsapp.broadcast.next');
    Route::post('/whatsapp/broadcast/{broadcast}/pause', [WhatsappController::class, 'broadcastPause'])
        ->whereNumber('broadcast')
        ->name('whatsapp.broadcast.pause');
    Route::post('/whatsapp/broadcast/{broadcast}/resume', [WhatsappController::class, 'broadcastResume'])
        ->whereNumber('broadcast')
        ->name('whatsapp.broadcast.resume');
    Route::post('/whatsapp/broadcast/{broadcast}/cancel', [WhatsappController::class, 'broadcastCancel'])
        ->whereNumber('broadcast')
        ->name('whatsapp.broadcast.cancel');
    Route::post('/whatsapp/broadcast/{broadcast}/send-now', [WhatsappController::class, 'broadcastSendNow'])
        ->whereNumber('broadcast')
        ->name('whatsapp.broadcast.send-now');
    Route::put('/whatsapp/reminders/settings', [WhatsappController::class, 'updateReminderSettings'])
        ->name('whatsapp.reminders.settings.update');
    Route::post('/whatsapp/reminders/run-now', [WhatsappController::class, 'runRemindersNow'])
        ->name('whatsapp.reminders.run-now');
});

