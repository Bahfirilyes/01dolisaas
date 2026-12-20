<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once dirname(__DIR__, 2).'/main.inc.php';
require_once __DIR__.'/class/zeroonerestodashboard.class.php';
require_once __DIR__.'/class/zeroonerestoexpense.class.php';
if (!isModEnabled('01resto') || !getDolGlobalInt('ZEROONERESTO_DASHBOARD', 1) || !empty($user->socid) || !$user->hasRight('01resto','stats','read')) accessforbidden();
$langs->loadLangs(array('main','bills','cashdesk','01resto@01resto'));
$today = dol_print_date(dol_now(), 'dayrfc', 'tzuserrel');
$period = GETPOST('period', 'alpha') ?: 'today';
$terminal = GETPOST('terminal', 'alphanohtml');
$terminal = $terminal === null ? '' : $terminal;
$page = GETPOSTINT('page');
$service = new ZeroOneRestoDashboard($db, $conf->entity, $conf->currency);
$errorMessage = '';
try {
    $date = new DateTimeImmutable($today, new DateTimeZone('UTC'));
    if ($period === 'today') $from = $to = $today;
    elseif ($period === 'yesterday') $from = $to = $date->modify('-1 day')->format('Y-m-d');
    elseif ($period === 'week') { $from = ZeroOneRestoDashboard::weekStart($today, getDolGlobalInt('MAIN_START_WEEK', 1)); $to = $today; }
    elseif ($period === 'month') { $from = $date->format('Y-m-01'); $to = $today; }
    elseif ($period === 'custom') { $from = (string) GETPOST('from', 'alphanohtml'); $to = (string) GETPOST('to', 'alphanohtml'); }
    else throw new RuntimeException('RestoDashInvalidDates');
    ZeroOneRestoDashboard::range($from, $to);
} catch (RuntimeException $error) {
    $errorMessage = $langs->trans($error->getMessage());
    $from = $to = $today;
}
$baseUrl = dol_buildpath('/01resto/dashboard.php', 1);
$url = static function ($extra = array()) use ($baseUrl,$from,$to,$terminal) {
    return $baseUrl.'?'.http_build_query(array_merge(array('mainmenu'=>'01resto','leftmenu'=>'dashboard','period'=>'custom','from'=>$from,'to'=>$to,'terminal'=>$terminal),$extra));
};
// Quick miscellaneous expense (standard "various payment", debit): no supplier, no invoice, no stock.
$expenseService = new ZeroOneRestoExpense($db, $conf->entity);
$canExpense = ZeroOneRestoExpense::available() && $user->hasRight('banque','modifier');
$canSeeExpenses = isModEnabled('bank') && $user->hasRight('banque','lire');
$expenseOpen = $canExpense && GETPOSTINT('expense') === 1;
$expenseError = '';
if (GETPOST('action', 'aZ09') === 'addExpense') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$canExpense) accessforbidden();
    try {
        $expenseService->create($user, (string) GETPOST('expense_date','alphanohtml'), (string) GETPOST('expense_label','alphanohtml'), (string) GETPOST('expense_amount','alphanohtml'),
            GETPOSTINT('expense_account'), (string) GETPOST('expense_mode','aZ09'), GETPOSTINT('expense_category'), (string) GETPOST('expense_note','alphanohtml'));
        setEventMessages($langs->trans('RestoExpenseSaved'), null, 'mesgs');
        header('Location: '.$url());
        exit;
    } catch (RuntimeException $error) {
        $expenseError = $langs->trans($error->getMessage());
        $expenseOpen = true;
    }
}
$data = null;
$terminals = array();
try { $data = $service->load($from,$to,$terminal,$page); $terminals = $service->terminals(); }
catch (RuntimeException $error) { $errorMessage = $langs->trans($error->getMessage()); }
$money = static function ($value) use ($conf) { return price($value,1,'',1,-1,2,$conf->currency); };
$escape = static function ($value) { return dol_escape_htmltag((string) $value); };
llxHeader('', $langs->trans('RestoDashTitle'));
print '<div class="resto-dashboard">';
$closingLink='';
if (isModEnabled('stock') && getDolGlobalInt('ZEROONERESTO_SERVICE_CLOSING',1) && $user->hasRight('01resto','closing','read') && $user->hasRight('stock','lire')) {
    if ($user->hasRight('01resto','closing','write') && $user->hasRight('stock','creer')) {
        // Opens tonight's sheet, creating it if needed: written in POST with a CSRF token through a hidden form,
        // the visible element is the same <a class="button"> as the period buttons (href = read-only list as fallback).
        $closingListUrl = dol_buildpath('/01resto/serviceclosing.php', 1).'?mainmenu=01resto&leftmenu=serviceclosing';
        $closingLink = '<form id="resto-tonight-form" method="post" action="'.dol_escape_htmltag($closingListUrl).'" style="display:none"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="tonight"></form>';
        $closingLink .= '<a class="button" href="'.dol_escape_htmltag($closingListUrl).'" title="'.dol_escape_htmltag($langs->trans('RestoClosingTonightHelp')).'" onclick="document.getElementById(\'resto-tonight-form\').submit();return false;">'.$langs->trans('RestoClosingTitle').'</a>';
    } else {
        $closingLink='<a class="button" href="'.dol_buildpath('/01resto/serviceclosing.php',1).'?mainmenu=01resto&leftmenu=serviceclosing">'.$langs->trans('RestoClosingTitle').'</a>';
    }
}
$expenseLink = $canExpense ? '<a class="button" style="background:#e67e22;border-color:#e67e22;color:#fff" href="'.dol_escape_htmltag($url(array('expense'=>1))).'#resto-expense">+ '.$langs->trans('RestoExpenseAdd').'</a> ' : '';
print load_fiche_titre($langs->trans('RestoDashTitle'), $expenseLink.$closingLink, 'chart-line');
if ($expenseOpen) {
    $retain = $expenseError !== '';
    $accounts = $expenseService->accounts(); $cashAccounts = $expenseService->cashAccounts(); $categories = $expenseService->categories(); $modes = $expenseService->modes();
    $field = static function ($name, $default) use ($retain) { return $retain ? (string) GETPOST($name, 'alphanohtml') : (string) $default; };
    $account = $retain ? GETPOSTINT('expense_account') : $expenseService->defaultAccount();
    print '<section class="resto-panel resto-expense" id="resto-expense"><h2>'.$langs->trans('RestoExpenseTitle').'</h2>';
    if ($expenseError !== '') print '<div class="error">'.dol_escape_htmltag($expenseError).'</div>';
    if (!$accounts) print '<div class="warning">'.$langs->trans('RestoExpenseNoAccount').'</div>';
    else {
        print '<form method="post" action="'.dol_escape_htmltag($url(array('expense'=>1))).'#resto-expense" class="resto-cost-form">';
        print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="addExpense">';
        print '<label>'.$langs->trans('Date').'<input type="date" name="expense_date" value="'.dol_escape_htmltag($field('expense_date', $today)).'" max="'.dol_escape_htmltag($today).'" required></label>';
        print '<label>'.$langs->trans('RestoExpenseLabel').'<input type="text" name="expense_label" maxlength="255" value="'.dol_escape_htmltag($field('expense_label', '')).'" placeholder="'.dol_escape_htmltag($langs->transnoentities('RestoExpenseLabelExample')).'" required autofocus></label>';
        print '<label>'.$langs->trans('Amount').' ('.dol_escape_htmltag($conf->currency).')<input type="text" inputmode="decimal" name="expense_amount" value="'.dol_escape_htmltag($field('expense_amount', '')).'" placeholder="0,00" required class="width100"></label>';
        print '<label>'.$langs->trans('RestoExpenseAccount').'<select name="expense_account" id="expense_account">';
        foreach ($accounts as $id=>$name) print '<option value="'.$id.'" data-cash="'.(in_array($id,$cashAccounts,true)?1:0).'"'.($id===$account?' selected':'').'>'.dol_escape_htmltag($langs->trans($name)).'</option>';
        print '</select></label>';
        $mode = $field('expense_mode', 'LIQ');
        print '<label id="expense_mode_field">'.$langs->trans('PaymentMode').'<select name="expense_mode" id="expense_mode">';
        foreach ($modes as $code=>$name) print '<option value="'.dol_escape_htmltag($code).'"'.($code===$mode?' selected':'').'>'.dol_escape_htmltag($name).'</option>';
        print '</select></label>';
        if ($categories) {
            $category = $retain ? GETPOSTINT('expense_category') : 0;
            print '<label>'.$langs->trans('RestoExpenseCategory').'<select name="expense_category"><option value="0">—</option>';
            foreach ($categories as $id=>$name) print '<option value="'.$id.'"'.($id===$category?' selected':'').'>'.dol_escape_htmltag($name).'</option>';
            print '</select></label>';
        }
        print '<label>'.$langs->trans('Note').'<input type="text" name="expense_note" maxlength="1000" value="'.dol_escape_htmltag($field('expense_note', '')).'"></label>';
        print '<div><button class="button button-save" type="submit">'.$langs->trans('Save').'</button> <a class="button button-cancel" href="'.dol_escape_htmltag($url()).'">'.$langs->trans('Cancel').'</a></div>';
        if (isModEnabled('category') && $user->hasRight('categorie','creer')) print '<p class="opacitymedium"><a href="'.DOL_URL_ROOT.'/categories/categorie_list.php?type=5">'.$langs->trans($categories ? 'RestoExpenseManageCategories' : 'RestoExpenseCreateCategories').'</a></p>';
        print '</form>';
        // A cash account only accepts cash: hide the mode there (the server forces it too).
        print '<script>(function(){var a=document.getElementById("expense_account"),m=document.getElementById("expense_mode"),f=document.getElementById("expense_mode_field");function s(){var c=a.options[a.selectedIndex].getAttribute("data-cash")==="1";f.style.display=c?"none":"";if(c){m.value="LIQ";}}a.addEventListener("change",s);s();})();</script>';
    }
    print '</section>';
}
if ($errorMessage !== '') print '<div class="error">'.$escape($errorMessage).'</div>';
print '<nav class="resto-periods" aria-label="'.$escape($langs->transnoentities('RestoDashPeriod')).'">';
foreach (array('today'=>'RestoDashToday','yesterday'=>'RestoDashYesterday','week'=>'RestoDashWeek','month'=>'RestoDashMonth') as $key=>$label) {
    print '<a class="button'.($period===$key?' button-save':'').'" href="'.$escape($url(array('period'=>$key))).'">'.$langs->trans($label).'</a>';
}
print '</nav><form class="resto-filters" method="get" action="'.$escape($baseUrl).'">';
print '<input type="hidden" name="mainmenu" value="01resto"><input type="hidden" name="leftmenu" value="dashboard"><input type="hidden" name="period" value="custom">';
print '<label>'.$langs->trans('RestoDashFrom').' <input type="date" name="from" value="'.$escape($from).'" required></label>';
print '<label>'.$langs->trans('RestoDashTo').' <input type="date" name="to" value="'.$escape($to).'" required></label>';
print '<label>'.$langs->trans('RestoDashRegister').' <select name="terminal"><option value="">'.$langs->trans('RestoDashAllRegisters').'</option>';
foreach ($terminals as $item) print '<option value="'.$escape($item->terminal).'"'.((string)$item->terminal===$terminal?' selected':'').'>'.$escape($item->terminal).'</option>';
print '</select></label><button class="button" type="submit">'.$langs->trans('RestoDashApply').'</button></form>';

if ($data !== null) {
    $s = $data['summary']; $costs = $data['costs'];
    $cards = array(
        array('RestoDashRevenueTtc',$money($s->revenue_ttc),'teal'),
        array('RestoDashReceived',$money($s->received),''),
        array('RestoDashTickets',(string)(int)$s->sales,''),
        array('RestoDashAverage',$money($s->average),''),
        array('RestoDashProfit',$costs===null?$langs->trans('RestoDashProfitAllOnly'):$money($costs['profit']),$costs!==null && $costs['profit']<0?'negative':''),
    );
    print '<div class="resto-cards">';
    foreach ($cards as $card) {
        print '<article class="resto-card '.$card[2].'"><div class="resto-card-label">'.$langs->trans($card[0]).'</div><div class="resto-card-value">'.$card[1].'</div></article>';
    }
    print '</div><div class="resto-context">';
    print '<span>'.$langs->trans('RestoDashCredits').': <strong>'.((int)$s->credits).'</strong> · '.$money($s->credit_ttc).'</span>';
    print '<span>'.$langs->trans('RestoDashPending').': <strong>'.((int)$data['pending']->orders).'</strong> · '.$money($data['pending']->amount).'</span>';
    print '</div>';

    print '<section class="resto-panel"><h2>'.$langs->trans('RestoDashEvolution').'</h2>';
    $max = max(1.0, ...array_map('abs', array_values($data['daily'])));
    print '<div class="resto-chart" role="img" aria-label="'.$escape($langs->transnoentities('RestoDashEvolution')).'">';
    $i=0; $interval=max(1,(int)ceil(count($data['daily'])/12));
    foreach ($data['daily'] as $day=>$amount) {
        $height = $amount==0?0:abs($amount)/$max*48;
        $label=substr($day,8,2).'/'.substr($day,5,2);
        print '<div class="resto-chart-day" title="'.$escape($day.' : '.strip_tags($money($amount))).'"><div class="resto-chart-track"><div class="resto-chart-zero"></div><div class="resto-chart-bar'.($amount<0?' is-negative':'').'" style="height:'.$height.'%;'.($amount<0?'top:50%':'bottom:50%').'"></div></div><span>'.($i%$interval===0?$label:'&nbsp;').'</span><span class="resto-sr">'.$escape(strip_tags($money($amount))).'</span></div>';
        $i++;
    }
    print '</div></section>';

    print '<section class="resto-panel"><h2>'.$langs->trans('RestoDashProfitTitle').'</h2>';
    if ($costs === null) print '<p>'.$langs->trans('RestoDashProfitAllRegisters').'</p>';
    else {
        $lines = array(
            array('RestoDashRevenueHt', $costs['revenue'], ''),
            array('RestoDashPurchases', -$costs['purchases'], $user->hasRight('fournisseur','facture','lire') ? DOL_URL_ROOT.'/fourn/facture/list.php?mainmenu=billing' : ''),
            array('RestoDashExpenses', -$costs['expenses'], $canSeeExpenses ? '#resto-expenses' : ''),
            array('RestoDashLabour', -$costs['labour'], ''),
        );
        print '<div class="div-table-responsive"><table class="noborder centpercent resto-profit">';
        foreach ($lines as $line) {
            $label = $langs->trans($line[0]);
            if ($line[2] !== '') $label = '<a href="'.$escape($line[2]).'">'.$label.'</a>';
            print '<tr class="oddeven"><td>'.$label.'</td><td class="right nowrap">'.$money($line[1]).'</td></tr>';
        }
        print '<tr class="liste_total"><td><strong>'.$langs->trans('RestoDashProfit').'</strong></td><td class="right nowrap"><strong'.($costs['profit']<0?' style="color:#c83b3b"':'').'>'.$money($costs['profit']).'</strong></td></tr>';
        print '</table></div>';
    }
    if ($canSeeExpenses) {
        $expenses = $expenseService->period($from, $to);
        print '<h3 id="resto-expenses">'.$langs->trans('RestoExpensePeriod').' <span class="badge">'.count($expenses['rows']).'</span> · '.$money($expenses['total']).'</h3>';
        if ($expenses['rows']) {
            print '<div class="div-table-responsive"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Date').'</th><th>'.$langs->trans('RestoExpenseLabel').'</th><th>'.$langs->trans('RestoExpenseCategory').'</th><th>'.$langs->trans('RestoExpenseAccount').'</th><th class="right">'.$langs->trans('Amount').'</th></tr>';
            foreach (array_slice($expenses['rows'], 0, 20) as $row) {
                print '<tr class="oddeven"><td class="nowrap">'.dol_print_date($db->jdate($row->datep),'day').'</td><td><a href="'.DOL_URL_ROOT.'/compta/bank/various_payment/card.php?id='.((int)$row->rowid).'">'.$escape($row->label).'</a></td><td>'.$escape($row->category).'</td><td>'.$escape($langs->trans((string)$row->account)).'</td><td class="right nowrap">'.$money($row->amount).'</td></tr>';
            }
            print '</table></div>';
        } else print '<p class="opacitymedium">'.$langs->trans('RestoExpenseNone').'</p>';
        print '<p><a href="'.DOL_URL_ROOT.'/compta/bank/various_payment/list.php">'.$langs->trans('RestoExpenseSeeAll').'</a></p>';
    }
    print '</section>';

    print '<section class="resto-panel"><h2>'.$langs->trans('RestoDashTopProducts').'</h2><div class="div-table-responsive"><table class="noborder centpercent">';
    print '<tr class="liste_titre"><th>'.$langs->trans('Product').'</th><th class="right">'.$langs->trans('Qty').'</th><th class="right">'.$langs->trans('RestoDashRevenueHt').'</th></tr>';
    foreach ($data['products'] as $product) print '<tr class="oddeven"><td>'.$escape($product->label).'</td><td class="right">'.$escape(price($product->quantity,0,'',1)).'</td><td class="right">'.$money($product->revenue_ht).'</td></tr>';
    if (!$data['products']) print '<tr><td colspan="3">'.$langs->trans('RestoDashNoSales').'</td></tr>';
    print '</table></div></section>';

    print '<section class="resto-panel"><h2>'.$langs->trans('RestoDashSalesList').' <span class="badge">'.((int)$s->documents).'</span></h2><div class="div-table-responsive"><table class="noborder centpercent">';
    print '<tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('Date').'</th><th>'.$langs->trans('RestoDashRegister').'</th><th>'.$langs->trans('Status').'</th><th class="right">'.$langs->trans('RestoDashAmount').'</th></tr>';
    foreach ($data['sales'] as $sale) {
        $status=(int)$sale->type===2?'RestoDashCredit':((int)$sale->paye===1?'RestoDashPaid':((int)$sale->fk_statut===2?'RestoDashClosed':'RestoDashToPay'));
        $ref=$escape($sale->ref);
        if ($user->hasRight('facture','lire')) $ref='<a href="'.DOL_URL_ROOT.'/compta/facture/card.php?facid='.((int)$sale->rowid).'">'.$ref.'</a>';
        print '<tr class="oddeven"><td>'.$ref.'</td><td>'.$escape($sale->datef).'</td><td>'.$escape($sale->pos_source).'</td><td>'.$langs->trans($status).'</td><td class="right nowrap">'.$money($sale->total_ttc).'</td></tr>';
    }
    if (!$data['sales']) print '<tr><td colspan="5">'.$langs->trans('RestoDashNoSales').'</td></tr>';
    print '</table></div><nav class="resto-pagination">';
    if ($data['page']>0) print '<a class="button" href="'.$escape($url(array('page'=>$data['page']-1))).'">'.$langs->trans('Previous').'</a>';
    print '<span>'.($data['page']+1).' / '.$data['pages'].'</span>';
    if ($data['page']+1<$data['pages']) print '<a class="button" href="'.$escape($url(array('page'=>$data['page']+1))).'">'.$langs->trans('Next').'</a>';
    print '</nav></section>';
}
print '</div>';
?>
<style>
.resto-dashboard{max-width:1600px;margin:auto}.resto-dashboard h2{font-size:1.1rem;margin:0 0 18px}.resto-periods,.resto-filters,.resto-context,.resto-cost-form{display:flex;flex-wrap:wrap;gap:12px;align-items:center}.resto-filters{padding:16px 0 24px}.resto-filters label{display:flex;gap:8px;align-items:center}.resto-cards{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}.resto-card,.resto-panel{background:var(--colorbackbody,#fff);border:1px solid #ddd;border-radius:10px;padding:20px;box-sizing:border-box}.resto-card.teal{border-top:4px solid #008a78}.resto-card.negative{border-top:4px solid #c83b3b}.resto-card-label{font-weight:600}.resto-card-value{font-size:1.7rem;font-weight:700;margin:14px 0;overflow-wrap:anywhere}.resto-context{padding:16px 0;justify-content:space-between}.resto-panel{margin-bottom:16px;min-width:0}.resto-cost-form{margin-top:16px}.resto-cost-form label{display:flex;flex-direction:column;gap:8px}.resto-cost-form p{flex-basis:100%}.resto-panel summary{cursor:pointer;font-weight:600}.resto-chart{display:flex;gap:5px;overflow-x:auto;padding:4px 0 12px;min-height:175px}.resto-chart-day{flex:1;min-width:24px;text-align:center;font-size:11px}.resto-chart-track{position:relative;height:140px}.resto-chart-zero{position:absolute;top:50%;height:1px;background:#ddd;width:100%}.resto-chart-bar{position:absolute;left:12%;width:76%;background:#008a78;border-radius:3px}.resto-chart-bar.is-negative{background:#c83b3b}.resto-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}.resto-pagination{display:flex;justify-content:center;align-items:center;gap:14px;margin-top:16px}.resto-dashboard .button{margin:0!important}@media(min-width:1400px){.resto-cards{grid-template-columns:repeat(5,minmax(0,1fr))}.resto-card-value{font-size:1.4rem}}@media(max-width:900px){.resto-cards{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:520px){.resto-cards{grid-template-columns:1fr}.resto-filters label{flex:1;justify-content:space-between}.resto-card-value{font-size:1.6rem}}
</style>
<?php
llxFooter();
$db->close();
