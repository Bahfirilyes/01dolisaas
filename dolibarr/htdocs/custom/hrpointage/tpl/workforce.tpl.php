<?php
/** Workforce interface, rendered after permission checks and action handling. */
declare(strict_types=1);
/** @var array<int,object> $employees */
/** @var array<int,object> $shifts */
/** @var array<string,mixed> $draft */
/** @var Translate $langs */
/** @var DoliDB $db */
/** @var Conf $conf */
'@phan-var-force array<int,object> $employees';
'@phan-var-force array<string,mixed> $draft';
'@phan-var-force Translate $langs';
'@phan-var-force DoliDB $db';
'@phan-var-force Conf $conf';
/** @var array<int,object> $advanceRows */
'@phan-var-force array<int,object> $advanceRows';
/** @var string $advanceSubmissionKey */
'@phan-var-force string $advanceSubmissionKey';
/** @var int|float $unpaidEarningsTotal */
'@phan-var-force int|float $unpaidEarningsTotal';
/** @var int|float $advanceTotal */
'@phan-var-force int|float $advanceTotal';
/** @var User $user */
'@phan-var-force User $user';
/** @var bool $canPay */
'@phan-var-force bool $canPay';
/** @var bool $paymentsReady */
'@phan-var-force bool $paymentsReady';
/** @var ?object $paymentConfig */
'@phan-var-force ?object $paymentConfig';
/** @var string $paymentSetupError */
'@phan-var-force string $paymentSetupError';
/** @var ?array<string,mixed> $paymentReview */
'@phan-var-force ?array<string,mixed> $paymentReview';
/** @var int|float $remainingTotal */
'@phan-var-force int|float $remainingTotal';
/** @var int|float $paidTotal */
'@phan-var-force int|float $paidTotal';
/** @var array<int,array<string,object>> $paidCalendar */
'@phan-var-force array<int,array<string,object>> $paidCalendar';
/** @var array<int,object> $shifts */
'@phan-var-force array<int,object> $shifts';
/** @var string $view */
'@phan-var-force string $view';
/** @var string $date */
'@phan-var-force string $date';
/** @var string $mode */
'@phan-var-force string $mode';
/** @var string $today */
'@phan-var-force string $today';
/** @var string $start */
'@phan-var-force string $start';
/** @var string $end */
'@phan-var-force string $end';
/** @var array<string,int> $counts */
'@phan-var-force array<string,int> $counts';
/** @var array<int,array<string,object>> $grid */
'@phan-var-force array<int,array<string,object>> $grid';
/** @var bool $canWrite */
'@phan-var-force bool $canWrite';
/** @var bool $canPayroll */
'@phan-var-force bool $canPayroll';
/** @var array<string,string> $statusLabels */
'@phan-var-force array<string,string> $statusLabels';
/** @var int $selectedEmployee */
'@phan-var-force int $selectedEmployee';
/** @var string $selectedDate */
'@phan-var-force string $selectedDate';
/** @var ?object $selected */
'@phan-var-force ?object $selected';
/** @var bool $showEditor */
'@phan-var-force bool $showEditor';
/** @var bool $formError */
'@phan-var-force bool $formError';
/** @var string $actionError */
'@phan-var-force string $actionError';
/** @var array<int,int> $activeEmployeeIds */
'@phan-var-force array<int,int> $activeEmployeeIds';
/** @var array<string,string> $viewLabels */
'@phan-var-force array<string,string> $viewLabels';
/** @var int $missingRates */
'@phan-var-force int $missingRates';
/** @var array<int,string> $days */
'@phan-var-force array<int,string> $days';
/** @var string $previousDate */
'@phan-var-force string $previousDate';
/** @var string $nextDate */
'@phan-var-force string $nextDate';
/** @var array<int,array<string,mixed>> $totals */
'@phan-var-force array<int,array<string,mixed>> $totals';
/** @var int|float $grandTotal */
'@phan-var-force int|float $grandTotal';
/** @var int|float $pending */
'@phan-var-force int|float $pending';
/** @var bool $periodError */
'@phan-var-force bool $periodError';
/** @var HRWorkforce $service */
'@phan-var-force HRWorkforce $service';
?>
<link rel="stylesheet" href="<?= hrEsc(dol_buildpath('/hrpointage/css/workforce.css', 1)) ?>?v=24">
<div class="hr-workforce">
    <header class="hr-heading">
        <div><div class="hr-eyebrow"><?= hrText('HRTeamManagement') ?></div><h1><?= hrText('HRWorkforce') ?></h1><p><?= hrText('HRWorkspaceHint') ?></p></div>
        <?php if ($canWrite): ?><a class="hr-btn hr-primary" href="<?= hrUrl(['view' => 'planning', 'new' => 1]) ?>#hr-edit">＋ <?= hrText('HRNewShift') ?></a><?php endif; ?>
    </header>
    <nav class="hr-nav" aria-label="<?= hrText('HRNavigation') ?>">
        <?php foreach ($viewLabels as $tab => $label): if (in_array($tab, ['overtime', 'advances', 'rates', 'payroll', 'history'], true) && !$canPayroll) { continue; } ?>
            <a <?= $view === $tab ? 'aria-current="page"' : '' ?> href="<?= hrUrl($tab === 'attendance' ? ['view' => $tab, 'date' => $today] : ['view' => $tab]) ?>"><?= hrText($label) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (!$employees): ?>
        <section class="hr-empty-state"><h2><?= hrText('HRWelcome') ?></h2><p><?= hrText('HRNoEmployees') ?></p></section>
    <?php else: ?>
        <?php if ($canPayroll && $missingRates && $view !== 'history'): ?>
            <div class="hr-notice"><span><?= $langs->trans('HRMissingRates', $missingRates) ?></span><a href="<?= hrUrl(['view' => 'rates']) ?>"><?= hrText('HRConfigureRates') ?> →</a></div>
        <?php endif; ?>
        <?php if (in_array($view, ['planning', 'attendance', 'overtime', 'advances', 'payroll'], true)): ?>
        <section class="hr-period" aria-label="<?= hrText('HRPeriod') ?>">
            <div class="hr-period-title"><span class="hr-eyebrow"><?= hrText($viewLabels[$view]) ?></span><h2><?= dol_print_date(dol_stringtotime($start.' 12:00:00'), 'day') ?><?= $start !== $end ? ' — '.dol_print_date(dol_stringtotime($end.' 12:00:00'), 'day') : '' ?></h2></div>
            <div class="hr-period-controls">
                <a class="hr-btn hr-icon" href="<?= hrUrl(['date' => $previousDate]) ?>" aria-label="<?= hrText('HRPrevious') ?>">‹</a>
                <a class="hr-btn" href="<?= hrUrl(['date' => $today]) ?>"><?= hrText('HRToday') ?></a>
                <a class="hr-btn hr-icon" href="<?= hrUrl(['date' => $nextDate]) ?>" aria-label="<?= hrText('HRNext') ?>">›</a>
                <?php if ($view !== 'attendance'): ?><div class="hr-segment" aria-label="<?= hrText('HRPeriod') ?>"><?php foreach (['week' => 'HRWeek', 'month' => 'HRMonth'] as $periodMode => $label): ?><a <?= $mode === $periodMode ? 'aria-current="true"' : '' ?> href="<?= hrUrl(['mode' => $periodMode]) ?>"><?= hrText($label) ?></a><?php endforeach; ?></div><?php endif; ?>
                <form method="get" class="hr-date-jump"><input type="hidden" name="view" value="<?= hrEsc($view) ?>"><input type="hidden" name="mode" value="<?= hrEsc($mode) ?>"><label class="hr-sr" for="hr-jump"><?= hrText('Date') ?></label><input type="date" id="hr-jump" name="date" value="<?= hrEsc($date) ?>" required><button class="hr-btn" type="submit"><?= hrText('HRGo') ?></button></form>
                <?php if ($view === 'planning'): ?><a class="hr-btn hr-print" href="<?= hrEsc(dol_buildpath('/hrpointage/planning_print.php', 1).'?'.http_build_query(['date' => $date, 'mode' => $mode])) ?>" target="_blank" rel="noopener" title="<?= hrText('HRPrintPlanningHelp') ?>"><?= img_picto('', 'fa-print', '', 0, 0, 1) ?> <?= hrText('HRPrintPlanning') ?></a><?php endif; ?>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($view === 'planning' || $view === 'attendance'): ?>
            <div class="hr-stats">
                <?php foreach (['planned', 'present', 'late', 'absent'] as $status): ?><div class="hr-stat hr-stat-<?= $status ?>"><span><?= hrText($statusLabels[$status]) ?></span><strong><?= $counts[$status] ?></strong><small><?= hrText($view === 'attendance' ? 'HRPeople' : 'HRDaysInPeriod') ?></small></div><?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="hr-list-tools">
            <h2><?= hrText($viewLabels[$view]) ?></h2>
            <div class="hr-list-filters"><label class="hr-search"><span aria-hidden="true">⌕</span><input type="search" id="hr-search" placeholder="<?= hrText('HRSearchEmployee') ?>" aria-label="<?= hrText('HRSearchEmployee') ?>"></label>
            <?php if ($view === 'attendance'): ?><label><span class="hr-sr"><?= hrText('HRStatus') ?></span><select id="hr-status-filter"><option value=""><?= hrText('HRAllStatuses') ?></option><?php foreach ($statusLabels as $status => $label): ?><option value="<?= $status ?>"><?= hrText($label) ?></option><?php endforeach; ?><option value="unscheduled"><?= hrText('HRUnscheduled') ?></option></select></label><?php endif; ?></div>
        </div>
        <p class="hr-no-results" id="hr-no-results" hidden role="status"><?= hrText('HRNoResults') ?></p>

        <?php if ($view === 'planning'): ?>
            <p class="hr-subtle"><?= hrText('HRPlanningShortHelp') ?></p>
            <div class="hr-scroll" role="region" aria-label="<?= hrText('HRPlanning') ?>" tabindex="0">
                <table class="hr-calendar <?= $mode === 'month' ? 'hr-month' : '' ?>"><caption class="hr-sr"><?= hrText('HRPlanning') ?></caption><thead><tr><th scope="col"><?= hrText('HREmployee') ?></th>
                    <?php foreach ($days as $day): $weekend = HRWorkforce::nonWorkingDay($day); ?><th scope="col" class="<?= $day === $today ? 'hr-today' : '' ?> <?= $weekend ? 'hr-weekend' : '' ?>"><span><?= dol_print_date(dol_stringtotime($day.' 12:00:00'), '%a') ?></span><strong><?= dol_print_date(dol_stringtotime($day.' 12:00:00'), '%d') ?></strong></th><?php endforeach; ?>
                </tr></thead><tbody>
                <?php foreach ($employees as $employeeId => $employee): $canEditEmployee = $canWrite && in_array($employeeId, $activeEmployeeIds, true); $employeeName = trim($employee->firstname.' '.$employee->lastname); ?>
                    <tr data-hr-person="<?= hrEsc($employeeName) ?>"><th scope="row"><span class="hr-person-name"><?= hrEsc($employeeName) ?></span><small><?= count($grid[$employeeId] ?? []) ?> <?= hrText('HRScheduledDays') ?></small></th>
                    <?php foreach ($days as $day): $shift = $grid[$employeeId][$day] ?? null; $isPaidDay = isset($paidCalendar[$employeeId][$day]); $canEditDay = $canEditEmployee && !$isPaidDay; $cellLabel = $employeeName.' · '.$day.' · '.$langs->transnoentities($shift ? $statusLabels[$shift->attendance] : 'HRAssign'); ?>
                        <td class="<?= $day === $today ? 'hr-today' : '' ?> <?= $selectedEmployee === $employeeId && $selectedDate === $day ? 'hr-selected' : '' ?>">
                            <?php if ($canEditDay): ?><a class="hr-cell <?= $shift ? 'hr-'.$shift->attendance : 'hr-empty' ?>" href="<?= hrUrl(['employee' => $employeeId, 'work_date' => $day]) ?>#hr-edit" <?= !$shift ? 'data-hr-assign' : '' ?> data-employee="<?= $employeeId ?>" data-employee-name="<?= hrEsc($employeeName) ?>" data-date="<?= hrEsc($day) ?>" aria-label="<?= hrEsc($cellLabel) ?>"><?php else: ?><div class="hr-cell <?= $shift ? 'hr-'.$shift->attendance : 'hr-empty' ?>"><?php endif; ?>
                            <?php if ($shift): ?><strong><?= HRWorkforce::clock((int) $shift->start_minute) ?><span class="hr-time-separator">–</span><?= HRWorkforce::clock((int) $shift->end_minute) ?></strong><?php if ((int) $shift->end_minute >= 1440): ?><small>+1 <?= hrText('HRDay') ?></small><?php endif; ?><span class="hr-status-label"><?= hrText($statusLabels[$shift->attendance]) ?></span><?php if ($shift->attendance === 'late'): ?><small>+<?= (int) $shift->late_minutes ?> min</small><?php endif; ?>
                            <?php else: ?><span aria-hidden="true">＋</span><span class="hr-empty-label"><?= hrText('HRAssign') ?></span><?php endif; ?>
                            <?php if ($isPaidDay): ?><small>✓ <?= hrText('HRPaid') ?></small><?php endif; ?><?= $canEditDay ? '</a>' : '</div>' ?>
                        </td>
                    <?php endforeach; ?></tr>
                <?php endforeach; ?>
                </tbody></table>
            </div>
            <div class="hr-legend"><?php foreach ($statusLabels as $status => $label): ?><span><i class="hr-dot hr-<?= $status ?>" aria-hidden="true"></i><?= hrText($label) ?></span><?php endforeach; ?></div>

            <?php if ($showEditor): ?>
            <section class="hr-panel hr-editor" id="hr-edit" aria-labelledby="hr-edit-title" tabindex="-1">
                <header class="hr-panel-heading"><div><span class="hr-eyebrow"><?= hrText($selected ? 'HREditDay' : 'HRAssignDay') ?></span><h2 id="hr-edit-title"><?= $selected ? hrEsc(trim($selected->firstname.' '.$selected->lastname)).' · '.hrEsc($selectedDate) : hrText('HRNewShift') ?></h2></div><a class="hr-btn" href="<?= hrUrl() ?>"><?= hrText('HRClose') ?></a></header>
                <?php if ($formError): ?><div class="hr-notice hr-error" role="alert"><?= $actionError ?><br><?= hrText('HRInputRetained') ?></div><?php endif; ?>
                <form method="post" class="hr-form" id="hr-shift-form" data-error="<?= $formError ? '1' : '0' ?>" data-unsaved="<?= hrText('HRUnsaved') ?>">
                    <input type="hidden" name="token" value="<?= newToken() ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="revision" value="<?= hrEsc($draft['revision']) ?>">
                    <fieldset><legend>1 · <?= hrText('HRWhoWhen') ?></legend><div class="hr-fields">
                        <label><?= hrText('HREmployee') ?><select name="employee" required <?= $selected ? 'disabled' : '' ?>><option value=""><?= hrText('HRChooseEmployee') ?></option><?php foreach ($employees as $id => $employee): if (!in_array($id, $activeEmployeeIds, true)) { continue; } ?><option value="<?= $id ?>" data-rate="<?= $canPayroll ? hrEsc($employee->daily_rate ?? '') : '' ?>" <?= (int) $draft['employee'] === $id ? 'selected' : '' ?>><?= hrEsc(trim($employee->firstname.' '.$employee->lastname)) ?></option><?php endforeach; ?></select></label>
                        <label><?= hrText('Date') ?><input type="date" name="work_date" value="<?= hrEsc($draft['work_date']) ?>" required <?= $selected ? 'readonly' : '' ?>></label>
                        <?php if ($selected): ?><input type="hidden" name="employee" value="<?= (int) $selected->fk_employee ?>"><?php endif; ?>
                    </div></fieldset>
                    <fieldset><legend>2 · <?= hrText('HRWorkingHours') ?></legend><div class="hr-fields">
                        <label><?= hrText('HRStart') ?><input type="time" name="start_time" value="<?= hrEsc($draft['start_time']) ?>" required></label>
                        <label><?= hrText('HREnd') ?><input type="time" name="end_time" value="<?= hrEsc($draft['end_time']) ?>" required></label>
                        <label><?= hrText('HRBreak') ?><input type="number" min="0" max="1439" name="break_minutes" value="<?= hrEsc($draft['break_minutes']) ?>" required></label>
                    </div><output id="hr-duration" class="hr-inline-summary" data-label="<?= hrText('HRNetDuration') ?>" data-night="<?= hrText('HROvernight') ?>" aria-live="polite"></output><p class="hr-subtle"><?= hrText('HROvernightHelp') ?></p></fieldset>
                    <fieldset><legend>3 · <?= hrText('HRStatus') ?></legend><div class="hr-fields">
                        <label><?= hrText('HRStatus') ?><select name="attendance" id="hr-attendance"><?php foreach ($statusLabels as $status => $label): ?><option value="<?= $status ?>" <?= $draft['attendance'] === $status ? 'selected' : '' ?>><?= hrText($label) ?></option><?php endforeach; ?></select></label>
                        <label id="hr-late-field"><?= hrText('HRLateMinutes') ?><input type="number" name="late_minutes" min="0" max="1440" value="<?= hrEsc($draft['late_minutes']) ?>" required></label>
                        <label id="hr-manual-deduction-field"><?= hrText('HRManualDeduction') ?> (<?= hrEsc($conf->currency) ?>)<input type="number" name="manual_deduction" min="0" step="0.01" value="<?= hrEsc($draft['manual_deduction']) ?>" placeholder="<?= hrText('HRAutomaticDeduction') ?>"><small><?= hrText('HRManualDeductionHelp') ?></small></label>
                    </div><p class="hr-subtle"><?= hrText('HRStatusHelp') ?></p></fieldset>
                    <details class="hr-advanced" <?= $formError ? 'open' : '' ?>><summary><?= hrText('HRMoreOptions') ?></summary><div class="hr-fields">
                        <?php if ($canPayroll): ?><label><?= hrText('HRDailyRate') ?> (<?= hrEsc($conf->currency) ?>)<input type="number" name="daily_rate" min="0" max="100000000" step="0.01" value="<?= hrEsc($draft['daily_rate']) ?>" placeholder="<?= hrText('HRDefaultRate') ?>"><small id="hr-rate-hint" data-label="<?= hrText('HRAppliedRate') ?>"><?= hrText('HRKeepRate') ?></small></label><?php endif; ?>
                        <label><?= hrText('Note') ?><textarea name="note" rows="2" maxlength="2000"><?= hrEsc($draft['note']) ?></textarea></label>
                    </div></details>
                    <footer class="hr-form-footer"><a class="hr-btn" href="<?= hrUrl() ?>"><?= hrText('Cancel') ?></a><button class="hr-btn hr-primary" type="submit"><?= hrText('HRSaveDay') ?></button></footer>
                </form>
                <?php if ($selected): ?><details class="hr-delete-zone"><summary><?= hrText('HRDeleteDay') ?></summary><form method="post"><input type="hidden" name="token" value="<?= newToken() ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="shiftid" value="<?= (int) $selected->rowid ?>"><input type="hidden" name="revision" value="<?= (int) $selected->revision ?>"><label><input type="checkbox" required> <?= hrText('HRConfirmDelete') ?></label> <button class="hr-btn hr-danger" type="submit"><?= hrText('Delete') ?></button></form></details><?php endif; ?>
            </section>
            <?php endif; ?>
        <?php elseif ($view === 'attendance'): ?>
            <p class="hr-subtle"><?= hrText('HRAttendanceHelp') ?></p>
            <div class="hr-attendance-list">
                <?php foreach ($employees as $id => $employee): $shift = $grid[$id][$date] ?? null; $employeeName = trim($employee->firstname.' '.$employee->lastname); $isActive = in_array($id, $activeEmployeeIds, true); $isPaidDay = isset($paidCalendar[$id][$date]); ?>
                <article class="hr-attendance-card" data-hr-person="<?= hrEsc($employeeName) ?>" data-hr-status="<?= $shift ? $shift->attendance : 'unscheduled' ?>">
                    <div class="hr-attendance-person"><strong><?= hrEsc($employeeName) ?></strong><span><?= $shift ? HRWorkforce::clock((int) $shift->start_minute).' – '.HRWorkforce::clock((int) $shift->end_minute).((int) $shift->end_minute >= 1440 ? ' (+1)' : '') : hrText('HRUnscheduled') ?></span></div>
                    <div><span class="hr-badge hr-<?= $shift ? $shift->attendance : 'none' ?>"><?= hrText($shift ? $statusLabels[$shift->attendance] : 'HRUnscheduled') ?></span><?php if ($shift && $shift->attendance === 'late'): ?><small class="hr-late-detail">+<?= (int) $shift->late_minutes ?> min</small><?php endif; ?></div>
                    <?php if ($canWrite && $shift && $date <= $today && $isActive && !$isPaidDay): ?>
                        <form method="post" class="hr-quick-form"><input type="hidden" name="token" value="<?= newToken() ?>"><input type="hidden" name="action" value="attendance"><input type="hidden" name="shiftid" value="<?= (int) $shift->rowid ?>"><input type="hidden" name="revision" value="<?= (int) $shift->revision ?>">
                            <button class="hr-btn hr-positive" name="attendance" value="present" type="submit" <?= $shift->attendance === 'present' ? 'disabled' : '' ?>>✓ <?= hrText('HRPresent') ?></button>
                            <button class="hr-btn hr-danger" name="attendance" value="absent" type="submit" <?= $shift->attendance === 'absent' ? 'disabled' : '' ?>><?= hrText('HRAbsent') ?></button>
                            <details class="hr-late-control"><summary class="hr-btn"><?= hrText('HRLate') ?></summary><div><label><?= hrText('HRLateMinutes') ?><input type="number" name="late_minutes" min="1" max="1440" value="<?= $formError && GETPOSTINT('shiftid') === (int) $shift->rowid ? hrEsc(GETPOSTINT('late_minutes')) : max(1, (int) $shift->late_minutes) ?>"></label><label><?= hrText('HRManualDeduction') ?> (<?= hrEsc($conf->currency) ?>)<input type="number" name="manual_deduction" min="0" max="<?= hrEsc($shift->daily_rate) ?>" step="0.01" value="<?= hrEsc($formError && GETPOSTINT('shiftid') === (int) $shift->rowid ? GETPOST('manual_deduction', 'alphanohtml') : ($shift->manual_deduction ?? '')) ?>" placeholder="<?= hrText('HRAutomaticDeduction') ?>"></label><small><?= hrText('HRManualDeductionHelp') ?></small><button class="hr-btn" type="submit" name="attendance" value="late"><?= hrText('Confirm') ?></button></div></details>
                        </form>
                    <?php endif; ?>
                    <?php if ($isPaidDay): ?><span class="hr-badge hr-present">✓ <?= hrText('HRPaid') ?></span><?php endif; ?>
                    <?php if ($canWrite && $isActive && !$isPaidDay): ?><a class="hr-text-link" href="<?= hrUrl(['view' => 'planning', 'employee' => $id, 'work_date' => $date]) ?>#hr-edit"><?= hrText($shift ? 'Modify' : 'HRAssign') ?> →</a><?php endif; ?>
                </article>
                <?php endforeach; ?>
            </div>
        <?php elseif ($view === 'overtime'): require __DIR__.'/overtime.tpl.php'; ?>
        <?php elseif ($view === 'advances'): require __DIR__.'/advances.tpl.php'; ?>
        <?php elseif ($view === 'rates'): ?>
            <div class="hr-panel hr-guide"><h3><?= hrText('HRRateGuideTitle') ?></h3><p><?= hrText('HRRateHelp') ?></p></div>
            <div class="hr-rate-list">
                <?php foreach ($employees as $id => $employee): if (!in_array($id, $activeEmployeeIds, true)) { continue; } $employeeName = trim($employee->firstname.' '.$employee->lastname); ?>
                    <article class="hr-rate-card" data-hr-person="<?= hrEsc($employeeName) ?>"><div><strong><?= hrEsc($employeeName) ?></strong><span class="hr-badge <?= $employee->daily_rate === null ? 'hr-late' : 'hr-present' ?>"><?= hrText($employee->daily_rate === null ? 'HRToConfigure' : 'HRConfigured') ?></span></div>
                    <form method="post"><input type="hidden" name="token" value="<?= newToken() ?>"><input type="hidden" name="action" value="rate"><input type="hidden" name="employee" value="<?= $id ?>"><label><?= hrText('HRDailyRate') ?><span class="hr-money-input"><input type="number" name="daily_rate" min="0" max="100000000" step="0.01" value="<?= hrEsc($formError && GETPOSTINT('employee') === $id ? GETPOST('daily_rate', 'alphanohtml') : ($employee->daily_rate === null ? '' : number_format((float) $employee->daily_rate, 2, '.', ''))) ?>" placeholder="0.00" required><span><?= hrEsc($conf->currency) ?> / <?= hrText('HRDay') ?></span></span></label><label><?= hrText('HROvertimeRate') ?><span class="hr-money-input"><input type="number" name="overtime_rate" min="0" max="100000000" step="0.01" value="<?= hrEsc($formError && GETPOSTINT('employee') === $id ? GETPOST('overtime_rate', 'alphanohtml') : (($employee->overtime_rate ?? null) === null ? '' : number_format((float) $employee->overtime_rate, 2, '.', ''))) ?>" placeholder="<?= hrText('HROvertimeRateNone') ?>"><span><?= hrEsc($conf->currency) ?> / <?= hrText('HRHour') ?></span></span></label><button class="hr-btn hr-primary" type="submit"><?= hrText('Save') ?></button></form></article>
                <?php endforeach; ?>
            </div>
        <?php elseif ($view === 'payroll'): ?>
            <?php if (!$paymentsReady || $paymentSetupError): ?><div class="hr-notice"><span><?= $paymentsReady ? $paymentSetupError : hrText('HRPaymentUpgradeRequired') ?></span><?php if ($user->admin): ?><a href="<?= hrEsc(dol_buildpath('/hrpointage/admin/setup.php', 1)) ?>"><?= hrText('HRPaymentSettings') ?> →</a><?php endif; ?></div><?php endif; ?>
            <?php if ($paymentReview !== null): require __DIR__.'/payroll_review.tpl.php'; endif; ?>

            <p class="hr-subtle"><?= hrText('HRSearchTotalHint') ?></p>
            <form method="get" class="hr-payroll-controls"><input type="hidden" name="view" value="payroll"><input type="hidden" name="date" value="<?= hrEsc($date) ?>"><input type="hidden" name="mode" value="<?= hrEsc($mode) ?>"><fieldset><legend><?= hrText('HRCustomPeriod') ?></legend><div class="hr-period-controls"><label><?= hrText('HRFrom') ?><input type="date" name="from" value="<?= hrEsc($periodError ? $from : $start) ?>" required></label><label><?= hrText('HRTo') ?><input type="date" name="to" value="<?= hrEsc($periodError ? $to : $end) ?>" required></label><label class="hr-check"><input type="checkbox" name="all_advances" value="1" <?= GETPOSTINT('all_advances') ? 'checked' : '' ?>><?= hrText('HRIncludeOldAdvances') ?></label><button class="hr-btn hr-primary" type="submit"><?= hrText('HRRecalculate') ?></button></div></fieldset></form>
            <?php if (!$periodError): ?>
            <div class="hr-payroll-summary"><div><span><?= hrText('HRRemainingToPay') ?></span><strong><?= price($remainingTotal) ?> <small><?= hrEsc($conf->currency) ?></small></strong><p><?= hrText('HRAlreadyPaid') ?> : <?= price($paidTotal) ?> <?= hrEsc($conf->currency) ?></p><p><?= hrText(GETPOSTINT('all_advances') ? 'HRAdvancesAllOn' : 'HRAdvancesPeriodOnly') ?></p></div><div class="hr-export-actions"><a class="hr-btn" href="<?= hrEsc(dol_buildpath('/hrpointage/payroll_export.php', 1).'?'.http_build_query(['from' => $start, 'to' => $end, 'all_advances' => GETPOSTINT('all_advances')])) ?>"><?= hrText('HRExportCSV') ?></a><button class="hr-btn" type="button" data-hr-print><?= hrText('HRPrint') ?></button></div></div>
            <?php if ($pending): ?><div class="hr-notice"><span><?= $langs->trans('HRPendingWarning', $pending) ?></span><a href="<?= hrUrl(['view' => 'planning', 'date' => $start]) ?>"><?= hrText('HRReviewPlanning') ?> →</a></div><?php endif; ?>
            <div class="hr-scroll hr-payroll-table"><table><thead><tr><th scope="col"><?= hrText('HREmployee') ?></th><th scope="col"><?= hrText('HRPaidDays') ?></th><th scope="col"><?= hrText('HRAbsent') ?></th><th scope="col"><?= hrText('HRPending') ?></th><th scope="col"><?= hrText('HRDeduction') ?></th><th scope="col"><?= hrText('HROvertime') ?></th><th scope="col"><?= hrText('HRAdvancesDeducted') ?></th><th scope="col"><?= hrText('HRAmount') ?> (<?= hrEsc($conf->currency) ?>)</th><th scope="col"><?= hrText('HRAlreadyPaid') ?></th><th scope="col"><?= hrText('HRRemainingToPay') ?></th><th scope="col"><?= hrText('HRPayment') ?></th></tr></thead><tbody>
                <?php foreach ($totals as $id => $total): ?><tr data-hr-person="<?= hrEsc($total['employee']) ?>"><th scope="row"><?= hrEsc($total['employee']) ?><details class="hr-payroll-detail"><summary><?= hrText('HRCalculationDetails') ?></summary><dl><dt><?= hrText('HRBase') ?></dt><dd><?= price($total['base']) ?></dd><dt><?= hrText('HRLateMinutes') ?></dt><dd><?= (int) $total['late'] ?></dd><dt><?= hrText('HRPlannedHours') ?></dt><dd><?= price($total['planned_hours'], 0, $langs, 1, 2, 2) ?></dd><dt><?= hrText('HRWorkedHours') ?></dt><dd><?= price($total['worked_hours'], 0, $langs, 1, 2, 2) ?></dd><dt><?= hrText('HRAdvanceCarryover') ?></dt><dd><?= price($total['advance_balance']) ?></dd></dl></details></th><td><?= (int) $total['days'] ?></td><td><?= (int) $total['absent'] ?></td><td><?= $total['pending'] ? '<span class="hr-badge hr-late">'.(int) $total['pending'].'</span>' : '—' ?></td><td><?= price($total['deduction']) ?></td><td><?= $total['overtime_hours'] > 0 ? price($total['overtime']).' <small>('.HROvertime::duration($total['overtime_hours'] * 60).')</small>' : '—' ?></td><td><?= price($total['advances']) ?></td><td class="hr-amount"><?= price($total['amount']) ?></td><td><?= price($total['paid']) ?></td><td class="hr-amount"><?= price($total['remaining']) ?></td><td class="hr-payment-action">
                    <?php if ($total['unpaid_earnings'] <= 0 && $total['settled_days'] > 0): ?><?php if ($total['salary_id']): ?><a class="hr-badge hr-present" href="<?= hrEsc(DOL_URL_ROOT.'/salaries/card.php?id='.(int) $total['salary_id']) ?>"><?= hrText('HRPaid') ?> ✓</a><?php else: ?><span class="hr-badge hr-present"><?= hrText('HRSettledByAdvance') ?> ✓</span><?php endif; ?>
                    <?php elseif ($total['unpaid_earnings'] > 0 && $canPay): ?><form method="post" action="<?= hrUrl() ?>#hr-payment-review"><?php hrPaymentFields((int) $id); ?><button class="hr-btn hr-primary" type="submit" <?= !$paymentConfig || $total['pending'] ? 'disabled' : '' ?> title="<?= hrText($total['pending'] ? 'HRPaymentPending' : 'HRReviewPayment') ?>"><?= hrText($total['remaining'] > 0 ? 'HRPaySalary' : 'HRSettleAdvance') ?></button></form>
                    <?php elseif ($total['unpaid_earnings'] > 0): ?><span class="hr-subtle"><?= hrText('HRPaymentPermissionRequired') ?></span><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?>
                </tbody><tfoot><tr><th colspan="5" scope="row"><?= hrText('HRTotal') ?></th><td><?= price(array_sum(array_column($totals, 'overtime'))) ?></td><td><?= price($advanceTotal) ?></td><td class="hr-amount"><?= price($grandTotal) ?></td><td><?= price($paidTotal) ?></td><td class="hr-amount"><?= price($remainingTotal) ?></td><td></td></tr></tfoot></table></div>
            <?php if ($canPay): ?><div class="hr-pay-all"><div><strong><?= hrText('HRPayAllTitle') ?></strong><p class="hr-subtle"><?= hrText('HRPayAllHelp') ?></p></div><form method="post" action="<?= hrUrl() ?>#hr-payment-review"><?php hrPaymentFields(0); ?><button class="hr-btn hr-primary" type="submit" <?= !$paymentConfig || $unpaidEarningsTotal <= 0 ? 'disabled' : '' ?>><?= hrText('HRPayAll') ?></button></form></div><?php endif; ?>
            <details class="hr-panel hr-calculation-rules"><summary><?= hrText('HRCalculationRules') ?></summary><p><?= hrText('HRPayrollHelp') ?></p><p><?= hrText('HRNoDeduction') ?></p></details>
            <?php else: ?><div class="hr-notice hr-error" role="alert"><?= hrText('HRInvalidPeriod') ?></div><?php endif; ?>
        <?php else: ?>
            <p class="hr-subtle"><?= hrText('HRHistoryHelp') ?></p><div class="hr-history-list">
            <?php
            $sqlHistory = 'SELECT h.*,u.firstname,u.lastname,a.login FROM '.$db->prefix().'hrpointage_history h LEFT JOIN '.$db->prefix().'user u ON u.rowid=h.fk_employee LEFT JOIN '.$db->prefix().'user a ON a.rowid=h.fk_user_author WHERE h.entity='.(int) $conf->entity.' ORDER BY h.rowid DESC LIMIT 100';
            $historyResult = $service->query($sqlHistory);
            $historyCount = 0;
            while ($history = $db->fetch_object($historyResult)):
                $historyCount++;
                $detail = json_decode($history->detail, true) ?: [];
                $old = $detail['before'] ?? [];
                $after = $detail['after'] ?? [];
                $employeeName = trim($history->firstname.' '.$history->lastname);
                $operationLabels = ['overtime' => 'HRHistoryOvertime', 'overtimecancel' => 'HRHistoryOvertimeCancel', 'rate' => 'HRHistoryRate', 'shift' => empty($old) ? 'HRHistoryAssigned' : 'HRHistoryChanged', 'delete' => 'HRHistoryDeleted', 'payment' => 'HRHistoryPayment', 'advance' => 'HRHistoryAdvance', 'advancecancel' => 'HRHistoryAdvanceCancel'];
            ?>
                <article class="hr-history-card" data-hr-person="<?= hrEsc($employeeName) ?>"><div class="hr-history-marker" aria-hidden="true">•</div><div><strong><?= hrText($operationLabels[$history->action] ?? 'Action') ?></strong><p><?= hrEsc($employeeName) ?><?php if (!empty($after['date']) || !empty($old['work_date'])): ?> · <?= hrEsc($after['date'] ?? $old['work_date']) ?><?php endif; ?></p>
                    <?php if (in_array($history->action, ['overtime', 'overtimecancel'], true)): ?><p><?= hrEsc($detail['date'] ?? '') ?> · <?= HROvertime::duration(($detail['hours'] ?? 0) * 60) ?> · <?= price($detail['amount'] ?? 0) ?> <?= hrEsc($conf->currency) ?></p><?php elseif (in_array($history->action, ['advance', 'advancecancel'], true)): ?><p><?= hrEsc($detail['date'] ?? '') ?> · <?= price($detail['amount'] ?? 0) ?> <?= hrEsc($conf->currency) ?></p><?php elseif ($history->action === 'payment'): ?><p><?= price($detail['amount'] ?? 0) ?> <?= hrEsc($conf->currency) ?> · <?= hrEsc($detail['start'] ?? '') ?> → <?= hrEsc($detail['end'] ?? '') ?></p><?php if (!empty($detail['salary'])): ?><a href="<?= hrEsc(DOL_URL_ROOT.'/salaries/card.php?id='.(int) $detail['salary']) ?>"><?= hrText('HRViewSalary') ?> →</a><?php endif; ?><?php elseif ($history->action === 'rate'): ?><p><?= hrEsc($old['daily_rate'] ?? '—') ?> → <?= hrEsc($detail['daily_rate'] ?? '') ?> <?= hrEsc($conf->currency) ?></p><?php if (array_key_exists('overtime_rate', $detail)): ?><p><?= hrText('HROvertimeRate') ?> : <?= hrEsc($old['overtime_rate'] ?? '—') ?> → <?= hrEsc($detail['overtime_rate'] ?? '—') ?> <?= hrEsc($conf->currency) ?> / <?= hrText('HRHour') ?></p><?php endif; ?><?php elseif (!empty($after['attendance'])): ?><span class="hr-badge hr-<?= hrEsc($after['attendance']) ?>"><?= hrText($statusLabels[$after['attendance']] ?? 'HRStatus') ?></span><?php endif; ?>
                    <details><summary><?= hrText('HRSeeChanges') ?></summary><dl class="hr-change-list"><?php foreach (['start' => 'HRStart', 'end' => 'HREnd', 'break' => 'HRBreak', 'late' => 'HRLateMinutes', 'deduction' => 'HRManualDeduction', 'note' => 'Note'] as $field => $label): if (!array_key_exists($field, $after)) { continue; } $oldFields = ['start' => 'start_minute', 'end' => 'end_minute', 'break' => 'break_minutes', 'late' => 'late_minutes', 'deduction' => 'manual_deduction', 'note' => 'note']; $before = $old[$oldFields[$field]] ?? null; if ($before !== null && in_array($field, ['start', 'end'], true)) { $before = HRWorkforce::clock((int) $before); } ?><dt><?= hrText($label) ?></dt><dd><?= hrEsc($before ?? '—') ?> → <?= hrEsc($after[$field]) ?></dd><?php endforeach; ?></dl></details>
                </div><div class="hr-history-meta"><time><?= dol_print_date($db->jdate($history->date_creation), 'dayhour') ?></time><small><?= hrEsc($history->login) ?></small></div></article>
            <?php endwhile; ?>
            <?php if (!$historyCount): ?><div class="hr-empty-state"><h3><?= hrText('HRNoHistory') ?></h3><p><?= hrText('HRHistoryEmptyHint') ?></p></div><?php endif; ?></div>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($canWrite && $view === 'planning'): ?>
    <dialog class="hr-assign-dialog" id="hr-assign-dialog" aria-labelledby="hr-assign-title" data-reopen="<?= $formError && GETPOSTINT('quick_assign') ? '1' : '0' ?>">
        <form method="post" id="hr-assign-form">
            <h2 id="hr-assign-title"><?= hrText('HRAssignDay') ?></h2>
            <p id="hr-assign-context" class="hr-subtle"></p>
            <?php if ($formError && GETPOSTINT('quick_assign')): ?><div class="hr-notice hr-error" role="alert"><?= $actionError ?></div><?php endif; ?>
            <input type="hidden" name="token" value="<?= newToken() ?>">
            <input type="hidden" name="action" value="save"><input type="hidden" name="quick_assign" value="1">
            <input type="hidden" name="employee" value="<?= hrEsc($draft['employee']) ?>">
            <input type="hidden" name="work_date" value="<?= hrEsc($draft['work_date']) ?>">
            <input type="hidden" name="revision" value="0"><input type="hidden" name="attendance" value="planned">
            <input type="hidden" name="break_minutes" value="0"><input type="hidden" name="late_minutes" value="0">
            <div class="hr-fields">
                <label><?= hrText('HRStart') ?><input type="time" name="start_time" value="<?= hrEsc($draft['start_time']) ?>" required autofocus></label>
                <label><?= hrText('HREnd') ?><input type="time" name="end_time" value="<?= hrEsc($draft['end_time']) ?>" required></label>
            </div>
            <footer class="hr-form-footer"><button class="hr-btn" type="button" data-hr-dismiss><?= hrText('Cancel') ?></button><button class="hr-btn hr-primary" type="submit"><?= hrText('Save') ?></button></footer>
        </form>
    </dialog>
    <?php endif; ?>
    <footer class="hr-page-footer"><?= hrText('HRDailyPayBasis') ?> · <?= hrEsc($conf->currency) ?></footer>
</div>
<script src="<?= hrEsc(dol_buildpath('/hrpointage/js/workforce.js', 1)) ?>?v=24" defer></script>
