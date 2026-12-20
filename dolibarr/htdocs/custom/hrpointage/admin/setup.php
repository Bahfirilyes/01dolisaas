<?php
declare(strict_types=1);

/** Configure the account debited for HR Pointage salary payments. */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    define('CSRFCHECK_WITH_TOKEN', '1');
}
require __DIR__.'/../../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once __DIR__.'/../class/payroll.class.php';
/** @var DoliDB $db */
/** @var User $user */
/** @var Conf $conf */
/** @var Translate $langs */
'@phan-var-force DoliDB $db';
'@phan-var-force User $user';
'@phan-var-force Conf $conf';
'@phan-var-force Translate $langs';
if (!$user->admin || !empty($user->socid)) {
    accessforbidden();
}
$langs->loadLangs(['admin', 'banks', 'bills', 'salaries', 'cashdesk', 'workforce@hrpointage']);
$workforce = new HRWorkforce($db, (int) $conf->entity);
$payroll = new HRPayroll($db, (int) $conf->entity);
$action = GETPOST('action', 'aZ09');

/* Actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if ($action === 'installpayments') {
            foreach (['llx_hrpointage_payment.sql', 'llx_hrpointage_paidday.sql', 'llx_hrpointage_advance.sql', 'llx_hrpointage_recovery.sql', 'llx_hrpointage_deduction.sql'] as $file) {
                if (run_sql(__DIR__.'/../sql/'.$file, 1) <= 0) {
                    throw new RuntimeException('HRPaymentFailed');
                }
            }
        } elseif ($action === 'savepaymentsettings') {
            $accountId = GETPOSTINT('accountid');
            $modeId = GETPOSTINT('paymentmode');
            $sql = 'SELECT a.rowid,a.courant,c.code FROM '.$db->prefix().'bank_account a JOIN '.$db->prefix().'c_paiement c ON c.id='.$modeId;
            $sql .= ' WHERE a.rowid='.$accountId.' AND a.entity='.(int) $conf->entity.' AND a.clos=0';
            $sql .= " AND (a.currency_code='".$db->escape($conf->currency)."' OR (a.courant=2 AND (a.currency_code='' OR a.currency_code IS NULL))) AND c.active=1 AND c.type IN (1,2,3) AND c.entity IN (".getEntity('c_paiement').')';
            $selected = $db->fetch_object($workforce->query($sql));
            if (!$selected || ((int) $selected->courant === 2 && $selected->code !== 'LIQ') || ((int) $selected->courant !== 2 && $selected->code === 'LIQ')) {
                throw new RuntimeException('HRPaymentSetupRequired');
            }
            $db->begin();
            if (dolibarr_set_const($db, 'HRPOINTAGE_PAYMENT_ACCOUNT', $accountId, 'chaine', 0, '', $conf->entity) <= 0 || dolibarr_set_const($db, 'HRPOINTAGE_PAYMENT_MODE', $modeId, 'chaine', 0, '', $conf->entity) <= 0) {
                $db->rollback();
                throw new RuntimeException('HRPaymentFailed');
            }
            $db->commit();
        } else {
            throw new RuntimeException('HRPaymentFailed');
        }
        setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
        header('Location: '.dol_buildpath('/hrpointage/admin/setup.php', 1));
        exit;
    } catch (Throwable $error) {
        setEventMessages($langs->trans($error->getMessage()), null, 'errors');
    }
}

/* Views */
llxHeader('', $langs->trans('HRPaymentSettings'));
$form = new Form($db);
print '<link rel="stylesheet" href="'.dol_buildpath('/hrpointage/css/workforce.css', 1).'?v=23">';
print '<div class="hr-workforce"><h1>'.$langs->trans('HRPaymentSettings').'</h1><p>'.$langs->trans('HRPaymentSettingsHelp').'</p>';
print '<p><a class="hr-btn" href="'.dol_buildpath('/hrpointage/workforce.php?view=payroll', 1).'">← '.$langs->trans('HRPayroll').'</a></p>';
if (!isModEnabled('bank') || !isModEnabled('salaries')) {
    print '<div class="hr-notice">'.$langs->trans('HRPaymentModulesRequired').' <a href="'.DOL_URL_ROOT.'/admin/modules.php">'.$langs->trans('Modules').'</a></div>';
}
if (!$payroll->ready()) {
    print '<form method="post" class="hr-panel"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="installpayments"><p>'.$langs->trans('HRPaymentUpgradeRequired').'</p><button class="hr-btn hr-primary" type="submit">'.$langs->trans('HRInstallPayments').'</button></form>';
}
print '<form method="post" class="hr-panel hr-form"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="savepaymentsettings"><div class="hr-fields"><label>'.$langs->trans('AccountToDebit').'<select name="accountid" required><option value="">—</option>';
$sql = 'SELECT rowid,ref,label FROM '.$db->prefix().'bank_account WHERE entity='.(int) $conf->entity." AND clos=0 AND (currency_code='".$db->escape($conf->currency)."' OR (courant=2 AND (currency_code='' OR currency_code IS NULL))) ORDER BY ref";
$result = $workforce->query($sql);
$selectedAccount = GETPOSTISSET('accountid') ? GETPOSTINT('accountid') : getDolGlobalInt('HRPOINTAGE_PAYMENT_ACCOUNT');
while ($account = $db->fetch_object($result)) {
    print '<option value="'.(int) $account->rowid.'"'.($selectedAccount === (int) $account->rowid ? ' selected' : '').'>'.dol_escape_htmltag($account->ref.' — '.$langs->transnoentities($account->label).' ('.$conf->currency.')').'</option>';
}
print '</select></label><label>'.$langs->trans('PaymentMode');
$form->select_types_paiements(GETPOSTISSET('paymentmode') ? GETPOSTINT('paymentmode') : getDolGlobalInt('HRPOINTAGE_PAYMENT_MODE'), 'paymentmode', 'DBIT');
print '</label></div><p class="hr-subtle">'.$langs->trans('HRPaymentAccountHelp').'</p><div><button class="hr-btn hr-primary" type="submit">'.$langs->trans('Save').'</button></div></form></div>';
llxFooter();
$db->close();
