<?php
declare(strict_types=1);
/** @var array<int,object> $advanceRows Advances displayed for this period. */
/** @var array<int,object> $employees Employees. */
/** @var array<int,int> $activeEmployeeIds Active ids. */
/** @var string $today Today's date. */
/** @var string $advanceSubmissionKey Submission identity. */
/** @var bool $formError Failed submission. */
/** @var string $action Action. */
/** @var Conf $conf Configuration. */
'@phan-var-force array<int,object> $advanceRows';
'@phan-var-force array<int,object> $employees';
'@phan-var-force array<int,int> $activeEmployeeIds';
'@phan-var-force string $today';
'@phan-var-force string $advanceSubmissionKey';
'@phan-var-force bool $formError';
'@phan-var-force string $action';
'@phan-var-force Conf $conf';
?>
<p class="hr-subtle"><?= hrText('HRAdvanceHelp') ?></p>
<section class="hr-panel">
    <h3><?= hrText('HRNewAdvance') ?></h3>
    <form method="post" class="hr-form">
        <input type="hidden" name="token" value="<?= newToken() ?>"><input type="hidden" name="action" value="addadvance"><input type="hidden" name="submission_key" value="<?= hrEsc($advanceSubmissionKey) ?>">
        <div class="hr-fields">
            <label><?= hrText('HREmployee') ?><select name="advance_employee" required><option value=""><?= hrText('HRChooseEmployee') ?></option><?php foreach ($employees as $id => $employee): if (!in_array($id, $activeEmployeeIds, true)) { continue; } ?><option value="<?= $id ?>" <?= $formError && GETPOSTINT('advance_employee') === $id ? 'selected' : '' ?>><?= hrEsc(trim($employee->firstname.' '.$employee->lastname)) ?></option><?php endforeach; ?></select></label>
            <label><?= hrText('HRAdvanceDate') ?><input type="date" name="advance_date" value="<?= hrEsc($formError && $action === 'addadvance' ? GETPOST('advance_date', 'alphanohtml') : $today) ?>" max="<?= hrEsc($today) ?>" required></label>
            <label><?= hrText('Amount') ?> (<?= hrEsc($conf->currency) ?>)<input type="number" name="advance_amount" min="0.01" max="100000000" step="0.01" value="<?= hrEsc($formError && $action === 'addadvance' ? GETPOST('advance_amount', 'alphanohtml') : '') ?>" required></label>
            <label><?= hrText('Note') ?><input name="advance_note" maxlength="2000" value="<?= hrEsc($formError && $action === 'addadvance' ? GETPOST('advance_note', 'alphanohtml') : '') ?>"></label>
        </div>
        <div><button class="hr-btn hr-primary" type="submit"><?= hrText('HRSaveAdvance') ?></button></div>
    </form>
</section>
<div class="hr-stats">
    <div class="hr-stat"><span><?= hrText('HRAdvancesShown') ?></span><strong><?= price(array_sum(array_map(static function ($row) { return $row->canceled ? 0 : (float) $row->amount; }, $advanceRows))) ?></strong><small><?= hrEsc($conf->currency) ?></small></div>
    <div class="hr-stat hr-stat-present"><span><?= hrText('HRAdvanceRecovered') ?></span><strong><?= price(array_sum(array_column($advanceRows, 'recovered'))) ?></strong><small><?= hrEsc($conf->currency) ?></small></div>
    <div class="hr-stat hr-stat-late"><span><?= hrText('HRAdvanceBalance') ?></span><strong><?= price(array_sum(array_column($advanceRows, 'remaining'))) ?></strong><small><?= hrEsc($conf->currency) ?></small></div>
</div>
<div class="hr-rate-list">
<?php foreach (array_reverse($advanceRows) as $advance): ?>
    <article class="hr-rate-card" data-hr-person="<?= hrEsc(trim($advance->firstname.' '.$advance->lastname)) ?>">
        <div><strong><?= hrEsc(trim($advance->firstname.' '.$advance->lastname)) ?> · <?= price($advance->amount) ?> <?= hrEsc($conf->currency) ?></strong><span><?= hrEsc($advance->advance_date) ?></span>
            <span class="hr-badge <?= $advance->canceled ? 'hr-none' : ($advance->remaining > 0 ? 'hr-late' : 'hr-present') ?>"><?= hrText($advance->canceled ? 'HRAdvanceCanceled' : ($advance->remaining > 0 ? 'HRAdvanceOutstanding' : 'HRAdvanceSettled')) ?></span>
            <small><?= hrText('HRAdvanceRecovered') ?> : <?= price($advance->recovered) ?> · <?= hrText('HRAdvanceBalance') ?> : <?= price($advance->remaining) ?></small>
            <?php if ($advance->note): ?><small><?= hrEsc($advance->note) ?></small><?php endif; ?>
        </div>
        <?php if (!$advance->canceled && (float) $advance->recovered === 0.0): ?><details class="hr-delete-zone"><summary><?= hrText('HRCancelAdvance') ?></summary><form method="post"><input type="hidden" name="token" value="<?= newToken() ?>"><input type="hidden" name="action" value="canceladvance"><input type="hidden" name="advance_id" value="<?= (int) $advance->rowid ?>"><label><input type="checkbox" name="confirm_cancel" value="1" required> <?= hrText('HRConfirmAdvanceCancel') ?></label><button class="hr-btn hr-danger" type="submit"><?= hrText('Confirm') ?></button></form></details><?php endif; ?>
    </article>
<?php endforeach; ?>
</div>
<?php if (!$advanceRows): ?><p class="hr-empty-state"><?= hrText('HRNoAdvances') ?></p><?php endif; ?>
