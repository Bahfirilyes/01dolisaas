<?php
declare(strict_types=1);
/** @var array<int,object> $overtimeRows Overtime entries of the displayed period, newest first. */
/** @var array<int,object> $employees Employees. */
/** @var array<int,int> $activeEmployeeIds Active ids. */
/** @var string $today Today's date. */
/** @var string $overtimeSubmissionKey Submission identity. */
/** @var bool $formError Failed submission. */
/** @var string $action Action. */
/** @var Conf $conf Configuration. */
/** @var Translate $langs Translations. */
'@phan-var-force array<int,object> $overtimeRows';
'@phan-var-force array<int,object> $employees';
'@phan-var-force array<int,int> $activeEmployeeIds';
'@phan-var-force string $today';
'@phan-var-force string $overtimeSubmissionKey';
'@phan-var-force bool $formError';
'@phan-var-force string $action';
'@phan-var-force Conf $conf';
'@phan-var-force Translate $langs';
$overtimeActive = array_filter($overtimeRows, static function ($row) { return !$row->canceled; });
$overtimeHours = array_sum(array_map(static function ($row) { return (int) $row->minutes; }, $overtimeActive)) / 60;
$overtimeAmount = array_sum(array_map(static function ($row) { return (float) $row->amount; }, $overtimeActive));
$overtimeUnpaid = array_sum(array_map(static function ($row) { return (int) $row->fk_payment ? 0.0 : (float) $row->amount; }, $overtimeActive));
$missingOvertimeRates = [];
foreach ($employees as $id => $employee) {
    if (in_array($id, $activeEmployeeIds, true) && ($employee->overtime_rate ?? null) === null) {
        $missingOvertimeRates[] = trim($employee->firstname.' '.$employee->lastname);
    }
}
$retain = $formError && $action === 'addovertime';
?>
<p class="hr-subtle"><?= hrText('HROvertimeHelp') ?></p>
<?php if ($missingOvertimeRates): ?><div class="hr-notice"><span><?= $langs->trans('HROvertimeMissingRates', count($missingOvertimeRates)) ?></span><a href="<?= hrUrl(['view' => 'rates']) ?>"><?= hrText('HRConfigureRates') ?> →</a></div><?php endif; ?>
<section class="hr-panel">
    <h3><?= hrText('HRNewOvertime') ?></h3>
    <form method="post" class="hr-form">
        <input type="hidden" name="token" value="<?= newToken() ?>"><input type="hidden" name="action" value="addovertime"><input type="hidden" name="submission_key" value="<?= hrEsc($overtimeSubmissionKey) ?>">
        <div class="hr-fields">
            <label><?= hrText('HREmployee') ?><select name="overtime_employee" required><option value=""><?= hrText('HRChooseEmployee') ?></option><?php foreach ($employees as $id => $employee): if (!in_array($id, $activeEmployeeIds, true)) { continue; } $overtimeRate = $employee->overtime_rate ?? null; ?><option value="<?= $id ?>" <?= $overtimeRate === null ? 'disabled' : '' ?> <?= $retain && GETPOSTINT('overtime_employee') === $id ? 'selected' : '' ?>><?= hrEsc(trim($employee->firstname.' '.$employee->lastname)) ?> — <?= $overtimeRate === null ? hrText('HROvertimeRateNone') : price($overtimeRate).' '.hrEsc($conf->currency).' / '.hrText('HRHour') ?></option><?php endforeach; ?></select></label>
            <label><?= hrText('Date') ?><input type="date" name="overtime_date" value="<?= hrEsc($retain ? GETPOST('overtime_date', 'alphanohtml') : $today) ?>" max="<?= hrEsc($today) ?>" required></label>
            <label><?= hrText('HROvertimeHours') ?><input type="text" name="overtime_hours" maxlength="8" pattern="\s*[0-9]{1,2}(\s*([:hH]\s*[0-5]?[0-9]?|[.,][0-9]{1,2}))?\s*" placeholder="1:30" value="<?= hrEsc($retain ? GETPOST('overtime_hours', 'alphanohtml') : '') ?>" required><small><?= hrText('HROvertimeHoursHelp') ?></small></label>
            <label><?= hrText('Note') ?><input name="overtime_note" maxlength="2000" value="<?= hrEsc($retain ? GETPOST('overtime_note', 'alphanohtml') : '') ?>"></label>
        </div>
        <div><button class="hr-btn hr-primary" type="submit"><?= hrText('HRSaveOvertime') ?></button></div>
    </form>
</section>
<div class="hr-stats">
    <div class="hr-stat"><span><?= hrText('HROvertimeHoursTotal') ?></span><strong><?= HROvertime::duration($overtimeHours * 60) ?></strong><small>&nbsp;</small></div>
    <div class="hr-stat hr-stat-present"><span><?= hrText('HROvertimeAmountTotal') ?></span><strong><?= price($overtimeAmount) ?></strong><small><?= hrEsc($conf->currency) ?></small></div>
    <div class="hr-stat hr-stat-late"><span><?= hrText('HROvertimeUnpaid') ?></span><strong><?= price($overtimeUnpaid) ?></strong><small><?= hrEsc($conf->currency) ?></small></div>
</div>
<div class="hr-rate-list">
<?php foreach ($overtimeRows as $overtime): $name = trim($overtime->firstname.' '.$overtime->lastname); $isPaid = (bool) (int) $overtime->fk_payment; ?>
    <article class="hr-rate-card" data-hr-person="<?= hrEsc($name) ?>">
        <div><strong><?= hrEsc($name) ?> · <?= HROvertime::duration($overtime->minutes) ?></strong><span><?= dol_print_date(dol_stringtotime($overtime->work_date.' 12:00:00'), 'day') ?></span>
            <span class="hr-badge <?= $overtime->canceled ? 'hr-none' : ($isPaid ? 'hr-present' : 'hr-late') ?>"><?= hrText($overtime->canceled ? 'HROvertimeCanceled' : ($isPaid ? 'HRPaid' : 'HROvertimeToPay')) ?></span>
            <small><?= HROvertime::duration($overtime->minutes) ?> × <?= price($overtime->hourly_rate) ?> <?= hrEsc($conf->currency) ?> / <?= hrText('HRHour') ?> = <strong><?= price($overtime->amount) ?> <?= hrEsc($conf->currency) ?></strong></small>
            <?php if ($overtime->note): ?><small><?= hrEsc($overtime->note) ?></small><?php endif; ?>
        </div>
        <?php if (!$overtime->canceled && !$isPaid): ?><details class="hr-delete-zone"><summary><?= hrText('HRCancelOvertime') ?></summary><form method="post"><input type="hidden" name="token" value="<?= newToken() ?>"><input type="hidden" name="action" value="cancelovertime"><input type="hidden" name="overtime_id" value="<?= (int) $overtime->rowid ?>"><label><input type="checkbox" name="confirm_cancel" value="1" required> <?= hrText('HRConfirmOvertimeCancel') ?></label><button class="hr-btn hr-danger" type="submit"><?= hrText('Confirm') ?></button></form></details><?php endif; ?>
    </article>
<?php endforeach; ?>
</div>
<?php if (!$overtimeRows): ?><p class="hr-empty-state"><?= hrText('HRNoOvertime') ?></p><?php endif; ?>
