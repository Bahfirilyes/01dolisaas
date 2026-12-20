<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once dirname(__DIR__,2).'/main.inc.php';
require_once __DIR__.'/class/zeroonerestoclosing.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
$langs->loadLangs(array('main','stocks','01resto@01resto'));
$service=new ZeroOneRestoClosing($db,$conf->entity);
try { $service->authorize($user); } catch (RuntimeException $error) { accessforbidden($langs->trans($error->getMessage())); }
$canWrite=$user->hasRight('01resto','closing','write') && $user->hasRight('stock','creer');
$id=GETPOSTINT('id'); $action=GETPOST('action','aZ09'); $revision=GETPOSTINT('revision');
$base=dol_buildpath('/01resto/serviceclosing.php',1);
$link=static function($id=0,$review=false) use($base) { return $base.'?'.http_build_query(array('mainmenu'=>'01resto','leftmenu'=>'serviceclosing','id'=>$id,'review'=>$review?1:0)); };
$errorMessage='';
// Deletion follows Dolibarr's confirmation dialog: GET confirm_delete carrying a CSRF token.
if ($action==='confirm_delete' && GETPOST('confirm','alpha')==='yes') {
    if (!$canWrite || GETPOST('token','alpha')!==currentToken()) accessforbidden();
    try {
        $service->delete($user,$id);
        setEventMessages($langs->trans('RestoClosingDeleted'),null,'mesgs');
        header('Location: '.$link()); exit;
    } catch (RuntimeException $error) { $errorMessage=$langs->trans($error->getMessage()); $action=''; }
}
if (in_array($action,array('create','tonight','save','validate'),true)) {
    if ($_SERVER['REQUEST_METHOD']!=='POST' || !$canWrite) accessforbidden();
    try {
        if ($action==='tonight') {
            // Today, evening service, default warehouse (else the first open one); an existing sheet is reopened.
            $warehouseId=0;
            foreach($service->warehouses() as $warehouse) if (!$warehouseId || (int)$warehouse->rowid===getDolGlobalInt('ZEROONERESTO_DEFAULT_WAREHOUSE')) $warehouseId=(int)$warehouse->rowid;
            if (!$warehouseId) throw new RuntimeException('RestoClosingNoWarehouse');
            $id=$service->create($user,$warehouseId,dol_print_date(dol_now(),'dayrfc','tzuserrel'),'soir');
        } elseif ($action==='create') $id=$service->create($user,GETPOSTINT('warehouse'),(string)GETPOST('service_date','alphanohtml'),(string)GETPOST('service_slot','alpha'));
        elseif ($action==='save') $service->save($user,$id,$revision,GETPOST('counts','array'),(string)GETPOST('note','alphanohtml'));
        elseif ($action==='validate') { $service->validate($user,$id,$revision); setEventMessages($langs->trans('RestoClosingSaved'),null,'mesgs'); }
        header('Location: '.$link($id,$action==='save')); exit;
    } catch (RuntimeException $error) { $errorMessage=$langs->trans($error->getMessage()); if ($action==='create') $action='new'; }
}

// Standard list parameters.
$slots=array('midi'=>'RestoClosingLunch','soir'=>'RestoClosingDinner','journee'=>'RestoClosingDay');
$sortfield=GETPOST('sortfield','aZ09comma') ?: 'c.service_date';
$sortorder=GETPOST('sortorder','aZ09comma') ?: 'DESC';
$limit=GETPOSTINT('limit') ?: $conf->liste_limit;
$page=GETPOSTISSET('pageplusone') ? (GETPOSTINT('pageplusone')-1) : GETPOSTINT('page');
if ($page<0 || GETPOST('button_search','alpha') || GETPOST('button_removefilter','alpha')) $page=0;
$filters=array('ref'=>GETPOST('search_ref','alpha'),'date'=>GETPOST('search_date','alphanohtml'),'slot'=>GETPOST('search_slot','alpha'),'warehouse'=>GETPOSTINT('search_warehouse'),'status'=>GETPOST('search_status','alpha'));
if (GETPOST('button_removefilter','alpha') || GETPOST('button_removefilter.x','alpha')) $filters=array('ref'=>'','date'=>'','slot'=>'','warehouse'=>0,'status'=>'');

$sheet=null; $lines=array(); $warehouses=array(); $rows=array(); $total=0;
try {
    $warehouses=$service->warehouses();
    if ($id>0 && $action!=='delete') { $sheet=$service->sheet($id); $lines=$service->lines($id); }
    elseif ($action!=='new') list($rows,$total)=$service->search($filters,$sortfield,$sortorder,$limit,$limit*$page);
} catch (RuntimeException $error) { $errorMessage=$langs->trans($error->getMessage()); }
$escape=static function($v) { return dol_escape_htmltag((string)$v); };
$qty=static function($v) { return rtrim(rtrim(number_format((float)$v,6,'.',''),'0'),'.'); };
$today=dol_print_date(dol_now(),'dayrfc','tzuserrel');
$review=GETPOSTINT('review')===1;
$form=new Form($db);
llxHeader('',$langs->trans('RestoClosingTitle'));
if ($errorMessage!=='') setEventMessages($errorMessage,null,'errors');

if ($action==='new' && $canWrite) {
    // Creation card, like Dolibarr's "New" pages.
    print load_fiche_titre($langs->trans('RestoClosingNew'),'','clipboard-check');
    print '<p class="opacitymedium">'.$langs->trans('RestoClosingIntro').'</p>';
    print '<form method="post" action="'.$escape($base).'">';
    print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="create"><input type="hidden" name="mainmenu" value="01resto"><input type="hidden" name="leftmenu" value="serviceclosing">';
    print dol_get_fiche_head(array(),'');
    print '<table class="border centpercent tableforfieldcreate">';
    print '<tr><td class="titlefieldcreate fieldrequired">'.$langs->trans('Warehouse').'</td><td><select name="warehouse" class="minwidth200" required>';
    foreach($warehouses as $warehouse) print '<option value="'.((int)$warehouse->rowid).'"'.((int)$warehouse->rowid===getDolGlobalInt('ZEROONERESTO_DEFAULT_WAREHOUSE')?' selected':'').'>'.$escape($warehouse->ref).'</option>';
    print '</select></td></tr>';
    print '<tr><td class="fieldrequired">'.$langs->trans('Date').'</td><td><input type="date" name="service_date" value="'.$escape(GETPOST('service_date','alphanohtml')?:$today).'" max="'.$today.'" required></td></tr>';
    print '<tr><td class="fieldrequired">'.$langs->trans('RestoClosingService').'</td><td><select name="service_slot" class="minwidth100">';
    foreach($slots as $key=>$label) print '<option value="'.$key.'"'.($key===(GETPOST('service_slot','alpha')?:'soir')?' selected':'').'>'.$langs->trans($label).'</option>';
    print '</select></td></tr></table>';
    print dol_get_fiche_end();
    if (!$warehouses) print '<div class="warning">'.$langs->trans('RestoClosingNoWarehouse').'</div>';
    print '<div class="center"><input type="submit" class="button button-save" value="'.$escape($langs->trans('RestoClosingPrepare')).'"'.(!$warehouses?' disabled':'').'> &nbsp; <a class="button button-cancel" href="'.$escape($link()).'">'.$langs->trans('Cancel').'</a></div>';
    print '</form>';
} elseif (!$sheet) {
    if ($action==='delete' && $id>0 && $canWrite) {
        print $form->formconfirm($base.'?'.http_build_query(array('mainmenu'=>'01resto','leftmenu'=>'serviceclosing','id'=>$id)),$langs->trans('RestoClosingDeleteTitle'),$langs->trans('RestoClosingConfirmDelete','FS-'.$id),'confirm_delete','',0,1);
    }
    $param='&mainmenu=01resto&leftmenu=serviceclosing';
    if ($limit!=$conf->liste_limit) $param.='&limit='.((int)$limit);
    foreach(array('ref','date','slot','status') as $key) if ((string)$filters[$key]!=='') $param.='&search_'.$key.'='.urlencode((string)$filters[$key]);
    if ($filters['warehouse']) $param.='&search_warehouse='.((int)$filters['warehouse']);
    $num=count($rows);
    $newButton=dolGetButtonTitle($langs->trans('RestoClosingNew'),'','fa fa-plus-circle',$base.'?mainmenu=01resto&leftmenu=serviceclosing&action=new','',$canWrite?1:0);
    print '<form method="POST" id="searchFormList" action="'.$escape($base).'">';
    print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="formfilteraction" id="formfilteraction" value="list">';
    print '<input type="hidden" name="sortfield" value="'.$escape($sortfield).'"><input type="hidden" name="sortorder" value="'.$escape($sortorder).'"><input type="hidden" name="page" value="'.((int)$page).'">';
    print '<input type="hidden" name="mainmenu" value="01resto"><input type="hidden" name="leftmenu" value="serviceclosing">';
    print_barre_liste($langs->trans('RestoClosingHistory'),$page,$base,$param,$sortfield,$sortorder,'',$num,$total,'clipboard-check',0,$newButton,'',$limit,0,0,1);
    print '<div class="div-table-responsive"><table class="tagtable nobottomiftotal liste">';
    // Filter row.
    $statusChoices=array('0'=>$langs->trans('RestoClosingDraft'),'1'=>$langs->trans('RestoClosingValidated'));
    $slotChoices=array(); foreach($slots as $key=>$label) $slotChoices[$key]=$langs->trans($label);
    $warehouseChoices=array(); foreach($warehouses as $warehouse) $warehouseChoices[(int)$warehouse->rowid]=$warehouse->ref;
    print '<tr class="liste_titre_filter">';
    print '<td class="liste_titre"><input type="text" class="flat maxwidth75" name="search_ref" value="'.$escape($filters['ref']).'"></td>';
    print '<td class="liste_titre center"><input type="date" class="flat" name="search_date" value="'.$escape($filters['date']).'"></td>';
    print '<td class="liste_titre center">'.$form->selectarray('search_slot',$slotChoices,$filters['slot'],1,0,0,'',0,0,0,'','maxwidth125').'</td>';
    print '<td class="liste_titre">'.$form->selectarray('search_warehouse',$warehouseChoices,$filters['warehouse'],1,0,0,'',0,0,0,'','maxwidth150').'</td>';
    print '<td class="liste_titre center">'.$form->selectarray('search_status',$statusChoices,$filters['status'],1,0,0,'',0,0,0,'','maxwidth125').'</td>';
    print '<td class="liste_titre center maxwidthsearch">'.$form->showFilterButtons().'</td>';
    print '</tr>';
    // Sortable titles.
    print '<tr class="liste_titre">';
    print_liste_field_titre('Ref',$base,'c.rowid','',$param,'',$sortfield,$sortorder);
    print_liste_field_titre('Date',$base,'c.service_date','',$param,'',$sortfield,$sortorder,'center ');
    print_liste_field_titre('RestoClosingService',$base,'c.service_slot','',$param,'',$sortfield,$sortorder,'center ');
    print_liste_field_titre('Warehouse',$base,'w.ref','',$param,'',$sortfield,$sortorder);
    print_liste_field_titre('Status',$base,'c.status','',$param,'',$sortfield,$sortorder,'center ');
    print_liste_field_titre('',$base,'','',$param,'',$sortfield,$sortorder,'maxwidthsearch ');
    print '</tr>';
    foreach(array_slice($rows,0,$limit) as $row) {
        $rowId=(int)$row->rowid; $isDraft=(int)$row->status===0;
        $status=dolGetStatus($langs->trans($isDraft?'RestoClosingDraft':'RestoClosingValidated'),'','',$isDraft?'status0':'status4',5);
        print '<tr class="oddeven">';
        print '<td class="nowraponall"><a href="'.$escape($link($rowId)).'">'.img_picto('','clipboard-check','class="pictofixedwidth"').'FS-'.$rowId.'</a></td>';
        print '<td class="center">'.dol_print_date(dol_stringtotime($row->service_date.' 12:00:00'),'day').'</td>';
        print '<td class="center">'.$langs->trans($slots[$row->service_slot]??'RestoClosingService').'</td>';
        print '<td>'.$escape($row->warehouse).'</td>';
        print '<td class="center">'.$status.'</td>';
        print '<td class="center nowraponall">';
        if ($isDraft && $canWrite) {
            print '<a class="editfielda marginleftonly marginrightonly" href="'.$escape($link($rowId)).'">'.img_edit($langs->trans('Modify')).'</a>';
            print '<a class="marginleftonly marginrightonly" href="'.$escape($base.'?'.http_build_query(array('mainmenu'=>'01resto','leftmenu'=>'serviceclosing','action'=>'delete','id'=>$rowId,'token'=>newToken()))).'">'.img_delete($langs->trans('Delete')).'</a>';
        } else {
            print '<a href="'.$escape($link($rowId)).'">'.img_picto($langs->trans('RestoClosingView'),'eye').'</a>';
        }
        print '</td></tr>';
    }
    if (!$num) print '<tr><td colspan="6"><span class="opacitymedium">'.$langs->trans('NoRecordFound').'</span></td></tr>';
    print '</table></div></form>';
} else {
    print load_fiche_titre($langs->trans('RestoClosingTitle'),'<a href="'.$escape($link()).'">'.$langs->trans('RestoClosingHistory').'</a>','clipboard-check');

    $validated=(int)$sheet->status===1;
    $consumed=ZeroOneRestoClosing::consumedMode($sheet);
    $readOnly=$validated || $review || !$canWrite;
    $warehouseName='#'.$sheet->fk_warehouse;
    foreach($warehouses as $warehouse) if ((int)$warehouse->rowid===(int)$sheet->fk_warehouse) $warehouseName=$warehouse->ref;
    print '<section class="resto-closing-panel"><h2>FS-'.((int)$sheet->rowid).' · '.$escape($sheet->service_date).' · '.$langs->trans($slots[$sheet->service_slot]).'</h2>';
    print '<p>'.$langs->trans('Warehouse').': <strong>'.$escape($warehouseName).'</strong> — <span class="badge '.($validated?'badge-status4':'badge-status0').'">'.$langs->trans($validated?'RestoClosingValidated':'RestoClosingDraft').'</span></p>';
    if ($validated) print '<div class="ok">'.$langs->trans('RestoClosingValidatedHelp').' '.$escape($sheet->date_validation).' · '.$langs->trans('RestoClosingValidator').' #'.((int)$sheet->fk_user_validator).'</div>';
    else print '<p>'.$langs->trans($consumed?'RestoClosingConsumedHelp':'RestoClosingCountHelp').'</p>';
    print '<form method="post" action="'.$escape($link($id)).'">';
    print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="revision" value="'.((int)$sheet->revision).'">';
    print '<div class="div-table-responsive"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Product').'</th><th>'.$langs->trans('RestoClosingUnit').'</th><th class="right">'.$langs->trans('RestoClosingExpected').'</th><th class="right">'.$langs->trans($consumed?'RestoClosingConsumed':'RestoClosingCounted').'</th>';
    if ($readOnly) print '<th class="right">'.$langs->trans('RestoClosingAdjustment').'</th>'.($consumed?'<th class="right">'.$langs->trans('RestoClosingStockAfter').'</th>':'').'<th>'.$langs->trans('RestoClosingMovement').'</th>';
    print '</tr>';
    $counted=0; $changes=0;
    $postedCounts=$action==='save' && $errorMessage!==''?GETPOST('counts','array'):array();
    foreach($lines as $line) {
        $hasCount=$line->counted_qty!==null;
        if ($hasCount) { $counted++; if (ZeroOneRestoClosing::delta($sheet,$line)!=0) $changes++; }
        print '<tr class="oddeven"><td><a href="'.DOL_URL_ROOT.'/product/stock/product.php?id='.((int)$line->fk_product).'">'.$escape($line->product_label).'</a><br><span class="opacitymedium">'.$escape($line->product_ref).'</span></td><td>'.$escape($line->unit_label?:$langs->trans('RestoClosingProductUnit')).'</td><td class="right">'.$qty($line->expected_qty).'</td><td class="right">';
        if (!$readOnly) {
            $value=is_array($postedCounts) && array_key_exists($line->rowid,$postedCounts)?$postedCounts[$line->rowid]:($hasCount?$qty($line->counted_qty):'');
            print '<input aria-label="'.$escape($langs->transnoentities($consumed?'RestoClosingConsumed':'RestoClosingCounted').' — '.$line->product_label).'" type="text" inputmode="decimal" name="counts['.((int)$line->rowid).']" value="'.$escape($value).'" placeholder="'.$escape($langs->transnoentities($consumed?'RestoClosingNotUsed':'RestoClosingUncounted')).'" class="resto-count-input">';
        } else print $hasCount?$qty($line->counted_qty):$langs->trans($consumed?'RestoClosingNotUsed':'RestoClosingUncounted');
        print '</td>';
        if ($readOnly) {
            $delta=$hasCount?ZeroOneRestoClosing::delta($sheet,$line):null;
            print '<td class="right">'.($delta===null?'—':($delta>0?'+':'').$qty($delta)).'</td>';
            if ($consumed) print '<td class="right">'.$qty((float)$line->expected_qty+(float)$delta).'</td>';
            print '<td>';
            if ($validated && $line->fk_stock_movement) print '#'.((int)$line->fk_stock_movement);
            elseif ($delta===null || $delta==0) print $langs->trans('RestoClosingUnchanged');
            else print $langs->trans($delta<0?'RestoClosingOut':'RestoClosingIn');
            print '</td>';
        }
        print '</tr>';
    }
    print '</table></div>';
    if (!$lines) print '<div class="warning">'.$langs->trans('RestoClosingNoIngredients').'</div>';
    if (!$readOnly) {
        $note=$action==='save' && $errorMessage!==''?(string)GETPOST('note','alphanohtml'):(string)$sheet->note;
        print '<p><label>'.$langs->trans('RestoClosingNote').'<br><textarea name="note" rows="2" maxlength="500" class="centpercent">'.dol_escape_htmltag($note,0,1).'</textarea></label></p>';
        print '<p><button class="button" name="action" value="save" type="submit"'.(!$lines?' disabled':'').'>'.$langs->trans('RestoClosingReview').'</button></p>';
    } else {
        if ($sheet->note) print '<p>'.$langs->trans('RestoClosingNote').': '.$escape($sheet->note).'</p>';
        print '<p>'.$langs->trans('RestoClosingReviewSummary',$counted,$changes).'</p>';
        if (!$validated && $canWrite) {
            print '<p class="warning">'.$langs->trans($consumed?'RestoClosingConsumedValidationHelp':'RestoClosingValidationHelp').'</p>';
            print '<p><button class="button button-save" type="submit" name="action" value="validate"'.(!$counted?' disabled':'').'>'.$langs->trans('RestoClosingValidate').'</button> <a class="button" href="'.$escape($link($id)).'">'.$langs->trans('RestoClosingBackToEdit').'</a></p>';
        }
    }
    print '</form>';
    print '</section>';
}
print '<style>.resto-closing-panel{background:var(--colorbackbody,#fff);padding:20px;border:1px solid #ddd;border-radius:8px;margin:20px 0}.resto-closing-panel h2{font-size:1.15rem}.resto-count-input{width:140px;max-width:100%;text-align:right}.resto-closing-panel summary{cursor:pointer;margin-top:20px}.resto-closing-panel td{padding-top:12px;padding-bottom:12px}</style>';
llxFooter(); $db->close();
