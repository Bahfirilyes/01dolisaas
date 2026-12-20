<?php
declare(strict_types=1);

/** Printable staff planning (A4 landscape, no amounts) for the period displayed in the planning view. */
if (!defined('NOREQUIREMENU')) {
    define('NOREQUIREMENU', '1');
}
if (!defined('NOTOKENRENEWAL')) {
    define('NOTOKENRENEWAL', '1');
}
require __DIR__.'/../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once __DIR__.'/class/workforce.class.php';

/** @var DoliDB $db */
/** @var Conf $conf */
/** @var User $user */
/** @var Translate $langs */
/** @var Societe $mysoc */
'@phan-var-force DoliDB $db';
'@phan-var-force Conf $conf';
'@phan-var-force User $user';
'@phan-var-force Translate $langs';
'@phan-var-force Societe $mysoc';
$langs->loadLangs(['workforce@hrpointage']);
// Same access rules as the planning view of workforce.php.
if (!empty($user->socid) || !isModEnabled('hrpointage')) {
    accessforbidden();
}
$canRead = $user->admin || $user->hasRight('hrpointage', 'workforce', 'read');
if (!$canRead) {
    accessforbidden();
}
$date = GETPOST('date', 'alphanohtml') ?: dol_print_date(dol_now(), '%Y-%m-%d');
if (!HRWorkforce::validDate($date)) {
    $date = dol_print_date(dol_now(), '%Y-%m-%d');
}
$mode = GETPOST('mode', 'aZ09') === 'month' ? 'month' : 'week';
[$start, $end] = HRWorkforce::period($date, $mode);
$service = new HRWorkforce($db, (int) $conf->entity);

/* Actions */
// Read-only page: no action.

/* Views */
try {
    $employees = $service->employees();
    $shifts = $service->shifts($start, $end);
} catch (Throwable $error) {
    llxHeader('', $langs->trans('HRPrintPlanning'));
    print '<div class="error">'.$langs->trans('HRInstallRequired').'</div>';
    llxFooter();
    $db->close();
    exit;
}
// Same rows as the planning view: active employees plus inactive ones having a shift in the period.
$grid = [];
foreach ($shifts as $shift) {
    $grid[(int) $shift->fk_employee][$shift->work_date] = $shift;
    if (!isset($employees[(int) $shift->fk_employee])) {
        $employees[(int) $shift->fk_employee] = (object) ['rowid' => $shift->fk_employee, 'firstname' => $shift->firstname, 'lastname' => $shift->lastname];
    }
}
$days = [];
for ($day = $start; $day <= $end; $day = HRWorkforce::day($day, 1)) {
    $days[] = $day;
}
$absenceLabels = ['absent' => 'HRAbsent', 'paidleave' => 'HRPaidLeave'];

/**
 * Format a duration in minutes as hours.
 *
 * @param int $minutes Duration in minutes.
 * @return string Formatted duration, e.g. "37 h 30".
 */
function hrPrintDuration(int $minutes): string
{
    return sprintf('%d h %02d', intdiv($minutes, 60), $minutes % 60);
}

/**
 * Day timestamp at noon, to avoid timezone shifts when formatting.
 *
 * @param string $day ISO date.
 * @return int Timestamp.
 */
function hrPrintDay(string $day): int
{
    return (int) dol_stringtotime($day.' 12:00:00');
}

$title = $langs->trans('HRPrintTitle');
top_htmlhead('', $title, 1);
?>
<body class="hr-print-page">
<style>
@page { size: A4 landscape; margin: 10mm; }
body.hr-print-page { background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif; font-size: 11px; margin: 10mm; }
.hr-print-header { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #000; padding-bottom: 6px; margin-bottom: 10px; }
.hr-print-header h1 { font-size: 20px; margin: 0; color: #000; }
.hr-print-header .hr-print-company { font-size: 14px; font-weight: bold; }
.hr-print-header .hr-print-meta { text-align: right; }
.hr-print-toolbar { margin-bottom: 10px; }
.hr-print-toolbar button { font-size: 14px; padding: 6px 16px; cursor: pointer; }
table.hr-print-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
table.hr-print-table th, table.hr-print-table td { border: 1px solid #000; padding: 4px 3px; text-align: center; vertical-align: middle; color: #000; background: #fff; }
table.hr-print-table thead th { background: #e6e6e6; font-weight: bold; }
table.hr-print-table th.hr-print-name { text-align: left; width: 16%; }
table.hr-print-table th.hr-print-total, table.hr-print-table td.hr-print-total { width: 8%; font-weight: bold; }
table.hr-print-table tr { page-break-inside: avoid; break-inside: avoid; }
table.hr-print-table .hr-print-hours { font-weight: bold; white-space: nowrap; }
table.hr-print-table .hr-print-small { display: block; font-size: 9px; }
table.hr-print-table .hr-print-rest { color: #555; font-style: italic; }
table.hr-print-table .hr-print-absence { font-weight: bold; text-transform: uppercase; font-size: 10px; }
table.hr-print-month { font-size: 8px; }
table.hr-print-month .hr-print-small { font-size: 7px; }
@media print {
    body.hr-print-page { margin: 0; }
    .hr-print-toolbar { display: none !important; }
    table.hr-print-table thead th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
</style>
<div class="hr-print-toolbar"><button type="button" onclick="window.print();"><?= $langs->trans('HRPrintNow') ?></button></div>
<header class="hr-print-header">
    <div>
        <div class="hr-print-company"><?= dol_escape_htmltag((string) $mysoc->name) ?></div>
        <h1><?= $langs->trans('HRPrintTitle') ?></h1>
        <div><?= $langs->trans('HRPrintPeriod', dol_print_date(hrPrintDay($start), 'daytext'), dol_print_date(hrPrintDay($end), 'daytext')) ?></div>
    </div>
    <div class="hr-print-meta"><?= $langs->trans('HRPrintedOn', dol_print_date(dol_now(), 'dayhour', 'tzuserrel')) ?></div>
</header>
<?php if (!$employees): ?>
<p><?= $langs->trans('HRNoEmployees') ?></p>
<?php else: ?>
<table class="hr-print-table<?= $mode === 'month' ? ' hr-print-month' : '' ?>">
    <thead><tr>
        <th class="hr-print-name" scope="col"><?= $langs->trans('HREmployee') ?></th>
        <?php foreach ($days as $day): ?><th scope="col"><?= dol_escape_htmltag(dol_ucfirst((string) dol_print_date(hrPrintDay($day), '%a'))) ?><span class="hr-print-small"><?= dol_print_date(hrPrintDay($day), $mode === 'month' ? '%d' : 'day') ?></span></th><?php endforeach; ?>
        <th class="hr-print-total" scope="col"><?= $langs->trans('HRPrintTotalHours') ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($employees as $employeeId => $employee): $totalMinutes = 0; ?>
        <tr>
            <th class="hr-print-name" scope="row"><?= dol_escape_htmltag(trim($employee->firstname.' '.$employee->lastname)) ?></th>
            <?php foreach ($days as $day): $shift = $grid[$employeeId][$day] ?? null; ?>
            <td>
                <?php if (!$shift): ?>
                    <span class="hr-print-rest"><?= $langs->trans('HRPrintRest') ?></span>
                <?php elseif (isset($absenceLabels[$shift->attendance])): ?>
                    <span class="hr-print-absence"><?= $langs->trans($absenceLabels[$shift->attendance]) ?></span>
                <?php else: $totalMinutes += (int) $shift->end_minute - (int) $shift->start_minute - (int) $shift->break_minutes; ?>
                    <span class="hr-print-hours"><?= HRWorkforce::clock((int) $shift->start_minute) ?> – <?= HRWorkforce::clock((int) $shift->end_minute) ?><?= (int) $shift->end_minute >= 1440 ? ' (+1)' : '' ?></span>
                    <?php if ((int) $shift->break_minutes > 0): ?><span class="hr-print-small"><?= $langs->trans('HRPrintBreak', (int) $shift->break_minutes) ?></span><?php endif; ?>
                <?php endif; ?>
            </td>
            <?php endforeach; ?>
            <td class="hr-print-total"><?= $totalMinutes > 0 ? hrPrintDuration($totalMinutes) : '–' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
<script>window.addEventListener('load', function () { window.print(); });</script>
</body>
</html>
<?php
$db->close();
