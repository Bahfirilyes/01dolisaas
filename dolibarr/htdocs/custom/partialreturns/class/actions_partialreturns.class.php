<?php
/* Copyright (C) 2024 abb SuperAdmin <contact@ab1consult.com>
 * Copyright (C) 2024		MDW							<mdeweerd@users.noreply.github.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    partialreturns/class/actions_partialreturns.class.php
 * \ingroup partialreturns
 * \brief   Example hook overload.
 *
 * Put detailed description here.
 */

// Compatibilité Dolibarr 18 et 19+
if (file_exists(DOL_DOCUMENT_ROOT . '/core/class/commonhookactions.class.php')) {
    require_once DOL_DOCUMENT_ROOT . '/core/class/commonhookactions.class.php';
}

// Si la classe n'existe toujours pas (Dolibarr 18 et avant)
if (!class_exists('CommonHookActions')) {
    class CommonHookActions {}
}

/**
 * Class ActionsPartialreturns
 */
class ActionsPartialreturns extends CommonHookActions
{
	/**
	 * @var DoliDB Database handler.
	 */
	public $db;

	/**
	 * @var string Error code (or message)
	 */
	public $error = '';

	/**
	 * @var array Errors
	 */
	public $errors = array();


	/**
	 * @var array Hook results. Propagated to $hookmanager->resArray for later reuse
	 */
	public $results = array();

	/**
	 * @var ?string String displayed by executeHook() immediately after return
	 */
	public $resprints;

	/**
	 * @var int		Priority of hook (50 is used if value is not defined)
	 */
	public $priority;


	/**
	 * Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}


	/**
	 * Execute action
	 *
	 * @param	array			$parameters		Array of parameters
	 * @param	CommonObject    $object         The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
	 * @param	string			$action      	'add', 'update', 'view'
	 * @return	int         					Return integer <0 if KO,
	 *                           				=0 if OK but we want to process standard actions too,
	 *                            				>0 if OK and we want to replace standard actions.
	 */
	public function getNomUrl($parameters, &$object, &$action)
	{
		global $db, $langs, $conf, $user;
		$this->resprints = '';
		return 0;
	}
	private function printButtonScript($invoiceId = null)
	{
		global $langs;
		$useExplicitInvoiceId = (func_num_args() > 0);
		$langs->load("partialreturns@partialreturns");
		?>
		<script>
			$(document).ready(function() {
				var invoiceIdToCheck = <?php echo (int) $invoiceId; ?>;
				if (!<?php echo $useExplicitInvoiceId ? 'true' : 'false'; ?> && !invoiceIdToCheck && typeof placeid !== 'undefined') {
					invoiceIdToCheck = placeid;
				}
				var paymentBtn = $('.actionbutton').filter(function() {
					return $(this).attr('onclick') && $(this).attr('onclick').indexOf('CloseBill') !== -1;
				});
				function updatePaymentButton(response) {
					var isCredit = response === 'credit' || response === 'credit-paid';
					var isRefunded = response === 'credit-paid';
					var buttonLabel = isCredit ? '<?php echo dol_escape_js($langs->transnoentities("Refund")); ?>' : '<?php echo dol_escape_js($langs->transnoentities("Payment")); ?>';

					paymentBtn.find('.trunc').html('<span></span><div class="trunc">' + buttonLabel + '</div>');
					paymentBtn.prop('disabled', isRefunded);
					paymentBtn.toggleClass('disabled', isRefunded);
					paymentBtn.css({
						opacity: isRefunded ? '0.45' : '',
						cursor: isRefunded ? 'not-allowed' : ''
					});
				}
				if (paymentBtn.length && invoiceIdToCheck) {
					$.ajax({
						url: 'invoice.php?action=checktype&token=<?php echo newToken(); ?>&invoiceid=' + invoiceIdToCheck,
						success: function(response) {
							updatePaymentButton($.trim(response));
						}
					});
				} else if (paymentBtn.length) {
					// A new sale has no invoice id: clear the disabled state left by
					// the previously displayed refunded credit note.
					updatePaymentButton('standard');
				}
			});
		</script>
		<?php
	}

    /**
     * Overloading the doActions function : replacing the parent's function with the one below
     *
     * @param array $parameters Hook metadatas (context, etc...)
     * @param CommonObject $object The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
     * @param string $action Current action (if set). Generally create or edit or null
     * @param HookManager $hookmanager Hook manager propagated to allow calling another hook
     * @return  int                             Return integer < 0 on error, 0 on success, 1 to replace standard code
     */
    public function doActions($parameters, &$object, &$action, $hookmanager)
    {
        global $db, $conf, $user, $langs;
		$langs->load("partialreturns@partialreturns");
		$placeid = GETPOSTINT('placeid');
		$jsobject=new Facture($db);
		if ($placeid > 0) {
			$jsobject->fetch($placeid);
		}
		// creditnote and valid replace the current invoice during this request.
		// Their button state is refreshed after the new object is known, otherwise
		// a slower response for the source invoice can overwrite the correct label.
		if (!in_array($action, array('checktype', 'creditnote', 'valid'))) {
			$buttonInvoiceId = (is_object($object) && !empty($object->id)) ? $object->id : $placeid;
			$this->printButtonScript($buttonInvoiceId);
		}
		// Ajout de la gestion de nouvelle facture
		if ($action == 'delete') {
			?>
			<script>
				$(document).ready(function() {
					var paymentBtn = $('.actionbutton').filter(function() {
						return $(this).attr('onclick') && $(this).attr('onclick').indexOf('CloseBill') !== -1;
					});
					if (paymentBtn.length) {
						paymentBtn.find('.trunc').html('<span></span><div class="trunc"><?php echo $langs->trans("Payment"); ?></div>');
						paymentBtn.prop('disabled', false).removeClass('disabled').css({opacity: '', cursor: ''});
					}
				});
			</script>
			<?php
		}
		if ($action == "checktype") {
			$jsinvoiceid = GETPOSTINT('invoiceid');
			if ($jsinvoiceid > 0) {
				$result = $jsobject->fetch($jsinvoiceid);
				if ($result > 0 && $jsobject->type == Facture::TYPE_CREDIT_NOTE) {
					$isRefunded = !empty($jsobject->paye) || abs((float) $jsobject->getRemainToPay()) < 0.00001;
					echo $isRefunded ? 'credit-paid' : 'credit';
				} else {
					echo 'standard';
				}
				exit;
			}
		}
        if ($action == 'creditnote' && $user->hasRight('facture', 'creer')) {
            $invoice = $object;
            $placeid = $invoice->id;
            $error = 0;
			$socid      = GETPOSTINT('socid');
			$now = dol_now();
			$pay = GETPOST('pay', 'aZ09');
			$amountofpayment = price2num(GETPOST('amount', 'alphanohtml'));
			$term = empty($_SESSION["takeposterminal"]) ? 1 : $_SESSION["takeposterminal"];
			$requestedQty = GETPOST('qty', 'array');
			if (!is_array($requestedQty)) {
				$requestedQty = array();
			}
			$hasSelectedLine = false;
			foreach ($invoice->lines as $line) {
				$qty = isset($requestedQty[$line->id]) ? price2num($requestedQty[$line->id]) : 0;
				if (!is_numeric((string) $qty) || $qty < 0 || $qty > abs((float) $line->qty)) {
					setEventMessages($langs->trans('ErrorBadValueForParameter', 'qty'), null, 'errors');
					return -1;
				}
				$requestedQty[$line->id] = $qty;
				if ($qty > 0) {
					$hasSelectedLine = true;
				}
			}
			if (!$hasSelectedLine) {
				setEventMessages($langs->trans('ErrorFieldRequired', $langs->trans('Qty')), null, 'errors');
				return -1;
			}
			$db->begin();

            $creditnote = new Facture($db);
            $creditnote->socid = $invoice->socid;
            $creditnote->date = dol_now();
            $creditnote->module_source = 'takepos';
            $creditnote->pos_source = isset($_SESSION["takeposterminal"]) ? $_SESSION["takeposterminal"] : '';
            $creditnote->type = Facture::TYPE_CREDIT_NOTE;
            $creditnote->fk_facture_source = $placeid;
            //$creditnote->remise_absolue = $invoice->remise_absolue;
            //$creditnote->remise_percent = $invoice->remise_percent;
			$result = $creditnote->create($user);
			if ($result <= 0) {
				$db->rollback();
				setEventMessages($creditnote->error, $creditnote->errors, 'errors');
				return -1;
			}
			foreach ($invoice->lines as $key=>$line) {
				if ($requestedQty[$line->id] == 0) {
					unset($invoice->lines[$key]);
				} else {
					$invoice->lines[$key]->qty = $requestedQty[$line->id];
				}
			}
			$fk_parent_line = 0;
            foreach ($invoice->lines as $line) {
                // Reset fk_parent_line for no child products and special product
                if (($line->product_type != 9 && empty($line->fk_parent_line)) || $line->product_type == 9) {
                    $fk_parent_line = 0;
                }

                if (getDolGlobalInt('INVOICE_USE_SITUATION')) {
                    if (!empty($invoice->situation_counter)) {
                        $source_fk_prev_id = $line->fk_prev_id; // temporary storing situation invoice fk_prev_id
                        $line->fk_prev_id  = $line->id; // The new line of the new credit note we are creating must be linked to the situation invoice line it is created from
                        if (!empty($invoice->tab_previous_situation_invoice)) {
                            // search the last standard invoice in cycle and the possible credit note between this last and invoice
                            // TODO Move this out of loop of $invoice->lines
                            $tab_jumped_credit_notes = array();
                            $lineIndex = count($invoice->tab_previous_situation_invoice) - 1;
                            $searchPreviousInvoice = true;
                            while ($searchPreviousInvoice) {
                                if ($invoice->tab_previous_situation_invoice[$lineIndex]->situation_cycle_ref || $lineIndex < 1) {
                                    $searchPreviousInvoice = false; // find, exit;
                                    break;
                                } else {
                                    if ($invoice->tab_previous_situation_invoice[$lineIndex]->type == Facture::TYPE_CREDIT_NOTE) {
                                        $tab_jumped_credit_notes[$lineIndex] = $invoice->tab_previous_situation_invoice[$lineIndex]->id;
                                    }
                                    $lineIndex--; // go to previous invoice in cycle
                                }
                            }

                            $maxPrevSituationPercent = 0;
                            foreach ($invoice->tab_previous_situation_invoice[$lineIndex]->lines as $prevLine) {
                                if ($prevLine->id == $source_fk_prev_id) {
                                    $maxPrevSituationPercent = max($maxPrevSituationPercent, $prevLine->situation_percent);

                                    //$line->subprice  = $line->subprice - $prevLine->subprice;
                                    $line->total_ht  = $line->total_ht - $prevLine->total_ht;
                                    $line->total_tva = $line->total_tva - $prevLine->total_tva;
                                    $line->total_ttc = $line->total_ttc - $prevLine->total_ttc;
                                    $line->total_localtax1 = $line->total_localtax1 - $prevLine->total_localtax1;
                                    $line->total_localtax2 = $line->total_localtax2 - $prevLine->total_localtax2;

                                    $line->multicurrency_subprice  = $line->multicurrency_subprice - $prevLine->multicurrency_subprice;
                                    $line->multicurrency_total_ht  = $line->multicurrency_total_ht - $prevLine->multicurrency_total_ht;
                                    $line->multicurrency_total_tva = $line->multicurrency_total_tva - $prevLine->multicurrency_total_tva;
                                    $line->multicurrency_total_ttc = $line->multicurrency_total_ttc - $prevLine->multicurrency_total_ttc;
                                }
                            }

                            // prorata
                            $line->situation_percent = $maxPrevSituationPercent - $line->situation_percent;

                            //print 'New line based on invoice id '.$invoice->tab_previous_situation_invoice[$lineIndex]->id.' fk_prev_id='.$source_fk_prev_id.' will be fk_prev_id='.$line->fk_prev_id.' '.$line->total_ht.' '.$line->situation_percent.'<br>';

                            // If there is some credit note between last situation invoice and invoice used for credit note generation (note: credit notes are stored as delta)
                            $maxPrevSituationPercent = 0;
                            foreach ($tab_jumped_credit_notes as $index => $creditnoteid) {
                                foreach ($invoice->tab_previous_situation_invoice[$index]->lines as $prevLine) {
                                    if ($prevLine->fk_prev_id == $source_fk_prev_id) {
                                        $maxPrevSituationPercent = $prevLine->situation_percent;

                                        $line->total_ht  -= $prevLine->total_ht;
                                        $line->total_tva -= $prevLine->total_tva;
                                        $line->total_ttc -= $prevLine->total_ttc;
                                        $line->total_localtax1 -= $prevLine->total_localtax1;
                                        $line->total_localtax2 -= $prevLine->total_localtax2;

                                        $line->multicurrency_subprice  -= $prevLine->multicurrency_subprice;
                                        $line->multicurrency_total_ht  -= $prevLine->multicurrency_total_ht;
                                        $line->multicurrency_total_tva -= $prevLine->multicurrency_total_tva;
                                        $line->multicurrency_total_ttc -= $prevLine->multicurrency_total_ttc;
                                    }
                                }
                            }

                            // prorata
                            $line->situation_percent += $maxPrevSituationPercent;

                            //print 'New line based on invoice id '.$invoice->tab_previous_situation_invoice[$lineIndex]->id.' fk_prev_id='.$source_fk_prev_id.' will be fk_prev_id='.$line->fk_prev_id.' '.$line->total_ht.' '.$line->situation_percent.'<br>';
                        }
                    }
                }
                // We update field for credit notes
				$localtax_array = array($line->localtax1_type, $line->localtax1_tx, $line->localtax2_type, $line->localtax2_tx);
				$multicurrency_tx = !empty($invoice->multicurrency_tx) ? $invoice->multicurrency_tx : 1;
				$cal=calcul_price_total("$line->qty", "$line->subprice", "$line->remise_percent", "$line->tva_tx", "$line->localtax1_tx", "$line->localtax2_tx", 0, "HT", "$line->info_bits", "$line->product_type", "", "$localtax_array", (isset($line->situation_percent) ? $line->situation_percent : 100), $multicurrency_tx);

				$line->fk_facture = $creditnote->id;
                $line->fk_parent_line = $fk_parent_line;

                $line->subprice = -$line->subprice; // invert price for object
                // $line->pa_ht = $line->pa_ht; // we chose to have the buy/cost price always positive, so no inversion of the sign here
                $line->total_ht = -$cal[0];
                $line->total_tva = -$cal[1];
                $line->total_ttc = -$cal[2];
                $line->total_localtax1 = -$line->total_localtax1;
                $line->total_localtax2 = -$line->total_localtax2;

                $line->multicurrency_subprice = -$line->multicurrency_subprice;
                $line->multicurrency_total_ht = -$cal[16];
                $line->multicurrency_total_tva = -$cal[17];
                $line->multicurrency_total_ttc = -$cal[18];
				$result = $line->insert(0, 1); // When creating credit note with same lines than source, we must ignore error if discount already linked
				if ($result < 0) {
					$error++;
					setEventMessages($line->error, $line->errors, 'errors');
					break;
				}

                $creditnote->lines[] = $line; // insert new line in current object

                // Defined the new fk_parent_line
				if ($result > 0 && $line->product_type == 9) {
					$fk_parent_line = $result;
				}
			}
			if ($error) {
				$db->rollback();
				return -1;
			}

			if (!$error && $creditnote->update_price(1) < 0) {
				$error++;
				setEventMessages($creditnote->error, $creditnote->errors, 'errors');
			}
			if ($error) {
				$db->rollback();
				return -1;
			}
			if($amountofpayment>($creditnote->total_ttc*(-1))){
				$db->rollback();
				setEventMessages($langs->trans('ErrorPaymentAmountIsHigherThanInvoiceAmount'), null, 'errors');
				return 1;
            }
            // The credit note is create here. We must now validate it.

            $constantforkey = 'CASHDESK_NO_DECREASE_STOCK'.(isset($_SESSION["takeposterminal"]) ? $_SESSION["takeposterminal"] : '');
            $allowstockchange = getDolGlobalString($constantforkey) != "1";

            if (isModEnabled('stock') && !isModEnabled('productbatch') && $allowstockchange) {
                // If module stock is enabled and we do not setup takepo to disable stock decrease
                // The case for isModEnabled('productbatch') is processed few lines later.
                $savconst = getDolGlobalString('STOCK_CALCULATE_ON_BILL');
                $conf->global->STOCK_CALCULATE_ON_BILL = 1;	// We force setup to have update of stock on invoice validation/unvalidation

                $constantforkey = 'CASHDESK_ID_WAREHOUSE'.(isset($_SESSION["takeposterminal"]) ? $_SESSION["takeposterminal"] : '');

                dol_syslog("Validate invoice with stock change into warehouse defined into constant ".$constantforkey." = ".getDolGlobalString($constantforkey));

                // Validate invoice with stock change into warehouse getDolGlobalInt($constantforkey)
                // Label of stock movement will be the same as when we validate invoice "Invoice XXXX validated"
                $batch_rule = 0;	// Module productbatch is disabled here, so no need for a batch_rule.
                $res = $creditnote->validate($user, '', getDolGlobalString($constantforkey), 0, $batch_rule);
                if ($res < 0) {
                    $error++;
                    dol_htmloutput_errors($creditnote->error, $creditnote->errors, 1);
                }

                // Restore setup
                $conf->global->STOCK_CALCULATE_ON_BILL = $savconst;
			} else {
				$res = $creditnote->validate($user);
				if ($res < 0) {
					$error++;
					setEventMessages($creditnote->error, $creditnote->errors, 'errors');
				}
			}

			$paycode = $pay;
			$accountid = '';
			if ($pay == 'LIQ') {
				$paycode = 'LIQ'; // For backward compatibility
				$accountid = 'CASHDESK_ID_BANKACCOUNT_CASH'.$_SESSION["takeposterminal"];

			}
			if ($pay == 'CB') {
				$paycode = 'CB'; // For backward compatibility
				$accountid ='CASHDESK_ID_BANKACCOUNT_CB'.$_SESSION["takeposterminal"];
			}
			if ($pay == 'CHQ') {
				$paycode = 'CHQ'; // For backward compatibility
				$accountid ='CASHDESK_ID_BANKACCOUNT_CHEQUE'.$_SESSION["takeposterminal"];
			}

			// Retrieve paiementid
			$paiementid = 0;
			if ($paycode) {
				$sql = "SELECT id FROM ".MAIN_DB_PREFIX."c_paiement";
				$sql .= " WHERE entity IN (".getEntity('c_paiement').")";
				$sql .= " AND code = '".$db->escape($paycode)."'";
				$resql = $db->query($sql);
				if ($resql) {
					$obj = $db->fetch_object($resql);
					if ($obj) {
						$paiementid = $obj->id;
					}
				}
			}

            // Update stock for batch products
            if (!$error && $res >= 0) {
                if (isModEnabled('stock') && isModEnabled('productbatch') && $allowstockchange) {
                    // Update stocks
                    dol_syslog("Now we record the stock movement for each qualified line");

                    // The case !isModEnabled('productbatch') was processed few lines before.
                    require_once DOL_DOCUMENT_ROOT . "/product/stock/class/mouvementstock.class.php";
                    $constantforkey = 'CASHDESK_ID_WAREHOUSE'.$_SESSION["takeposterminal"];
                    $inventorycode = dol_print_date(dol_now(), 'dayhourlog');
                    // Label of stock movement will be "TakePOS - Invoice XXXX"
                    $labeltakeposmovement = 'TakePOS - '.$langs->trans("CreditNote").' '.$creditnote->ref;

                    foreach ($creditnote->lines as $line) {
                        // Use the warehouse id defined on invoice line else in the setup
                        $warehouseid = ($line->fk_warehouse ? $line->fk_warehouse : getDolGlobalInt($constantforkey));
                        //var_dump('fk_product='.$line->fk_product.' batch='.$line->batch.' warehouse='.$line->fk_warehouse.' qty='.$line->qty);exit;

						if (!empty($line->batch) && $warehouseid > 0) {
                            //$prod_batch = new Productbatch($db);
                            //$prod_batch->find(0, '', '', $line->batch, $warehouseid);

                            $mouvP = new MouvementStock($db);
                            $mouvP->setOrigin($creditnote->element, $creditnote->id);

                            $res = $mouvP->reception($user, $line->fk_product, $warehouseid, $line->qty, $line->price, $labeltakeposmovement, '', '', $line->batch, '', 0, $inventorycode);
                            if ($res < 0) {
                                dol_htmloutput_errors($mouvP->error, $mouvP->errors, 1);
                                $error++;
                            }
                        } else {
                            $mouvP = new MouvementStock($db);
                            $mouvP->setOrigin($creditnote->element, $creditnote->id);

                            $res = $mouvP->reception($user, $line->fk_product, $warehouseid, $line->qty, $line->price, $labeltakeposmovement, '', '', '', '', 0, $inventorycode);
                            if ($res < 0) {
                                dol_htmloutput_errors($mouvP->error, $mouvP->errors, 1);
                                $error++;
                            }
                        }
                    }
                }
            }

            if (!$error && $res >= 0) {
                $db->commit();
            } else {
                $creditnote->id = $placeid;	// Creation has failed, we reset to ID of source invoice so we go back to this one in action=history
                $db->rollback();
            }
                $placeid = $creditnote->id;

            $invoice = new Facture($db);
            $invoice->fetch($placeid);
            $sectionwithinvoicelink = '';
            if ($user->hasRight('takepos', 'run')) {
                $sectionwithinvoicelink .= '<!-- Section with invoice link -->'."\n";
                $sectionwithinvoicelink .= '<span style="font-size:120%;" class="center">';
                $sectionwithinvoicelink .= $invoice->getNomUrl(1, '', 0, 0, '', 0, 0, -1, '_backoffice')." - ";
                $remaintopay = $invoice->getRemainToPay()*-1;
                if ($remaintopay > 0 && $action== 'valid') {
                    $sectionwithinvoicelink .= $langs->trans('RemainToPay').': <span class="amountremaintopay" style="font-size: unset">'.price($remaintopay, 1, $langs, 1, -1, -1, $conf->currency).'</span>';
                } else {
                    if ($invoice->paye) {
                        $sectionwithinvoicelink .= '<span class="amountpaymentcomplete" style="font-size: unset">'.$langs->trans("BillStatusPaidBackOrConverted").'</span>';
                    } else {
                        $sectionwithinvoicelink .= $langs->trans('BillShortStatusValidated');
                    }
                }

                $sectionwithinvoicelink .= '</span><br>';
                if (getDolGlobalInt('TAKEPOS_PRINT_INVOICE_DOC_INSTEAD_OF_RECEIPT')) {
                    $sectionwithinvoicelink .= ' <a target="_blank" class="button" href="' . DOL_URL_ROOT . '/document.php?token=' . newToken() . '&modulepart=facture&file=' . $invoice->ref . '/' . $invoice->ref . '.pdf">Invoice</a>';
                } elseif (getDolGlobalString('TAKEPOS_PRINT_METHOD') == "takeposconnector") {
                    if (getDolGlobalString('TAKEPOS_PRINT_SERVER') && filter_var($conf->global->TAKEPOS_PRINT_SERVER, FILTER_VALIDATE_URL) == true) {
                        $sectionwithinvoicelink .= ' <button id="buttonprint" type="button" onclick="TakeposConnector('.$placeid.')">'.$langs->trans('PrintTicket').'</button>';
                    } else {
                        $sectionwithinvoicelink .= ' <button id="buttonprint" type="button" onclick="TakeposPrinting('.$placeid.')">'.$langs->trans('PrintTicket').'</button>';
                    }
                } elseif ((isModEnabled('receiptprinter') && getDolGlobalInt('TAKEPOS_PRINTER_TO_USE'.$term) > 0) || getDolGlobalString('TAKEPOS_PRINT_METHOD') == "receiptprinter") {
                    $sectionwithinvoicelink .= ' <button id="buttonprint" type="button" onclick="DolibarrTakeposPrinting('.$placeid.')">'.$langs->trans('PrintTicket').'</button>';
                } else {
                    $sectionwithinvoicelink .= ' <button id="buttonprint" type="button" onclick="Print('.$placeid.')">'.$langs->trans('PrintTicket').'</button>';
                    if (getDolGlobalString('TAKEPOS_PRINT_WITHOUT_DETAILS')) {
                        $sectionwithinvoicelink .= ' <button id="buttonprint" type="button" onclick="PrintBox('.$placeid.', \'without_details\')">'.$langs->trans('PrintWithoutDetails').'</button>';
                    }
                    if (getDolGlobalString('TAKEPOS_GIFT_RECEIPT')) {
                        $sectionwithinvoicelink .= ' <button id="buttonprint" type="button" onclick="Print('.$placeid.', 1)">'.$langs->trans('GiftReceipt').'</button>';
                    }
                }
                if (getDolGlobalString('TAKEPOS_EMAIL_TEMPLATE_INVOICE') && getDolGlobalInt('TAKEPOS_EMAIL_TEMPLATE_INVOICE') > 0) {
                    $sectionwithinvoicelink .= ' <button id="buttonsend" type="button" onclick="SendTicket('.$placeid.')">'.$langs->trans('SendTicket').'</button>';
                }

                if ($remaintopay <= 0 && getDolGlobalString('TAKEPOS_AUTO_PRINT_TICKETS') && $action != "history") {
                    $sectionwithinvoicelink .= '<script type="text/javascript">$("#buttonprint").click();</script>';
                }
            }
			// Replace the object passed by reference so the TakePOS response renders
			// the credit note id, lines and remaining amount instead of the source invoice.
			$object = $invoice;
			$this->resprints=$sectionwithinvoicelink;
			?>
			<script>
				// Keep the parent TakePOS state aligned with the newly created credit note.
				placeid = <?php echo (int) $placeid; ?>;
				$(document).ready(function() {
					var paymentBtn = $('.actionbutton').filter(function() {
						return $(this).attr('onclick') && $(this).attr('onclick').indexOf('CloseBill') !== -1;
					});
					if (paymentBtn.length) {
						paymentBtn.find('.trunc').html('<span></span><div class="trunc"><?php echo $langs->trans("Refund"); ?></div>');
						paymentBtn.prop('disabled', false).removeClass('disabled').css({opacity: '', cursor: ''});
					}
				});
			</script>
			<?php
			return 1;
        }
		elseif ($action == 'valid' && (GETPOST('qty', 'array') || $object->type == Facture::TYPE_CREDIT_NOTE)){
			if ($object->type != Facture::TYPE_CREDIT_NOTE){
				$invoiceid = GETPOSTINT('invoiceid');
				$invoice = new Facture($db);
				if ($invoiceid <= 0 || $invoice->fetch($invoiceid) <= 0) {
					setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
					return -1;
				}
			}else{
				$invoice=$object;
			}
			// A credit note must always use the refund workflow. Do not rely on the
			// translated button label to select a financial operation.
			if ($invoice->type == Facture::TYPE_CREDIT_NOTE) {
			$socid = $invoice->socid;
			$pay = GETPOST('pay', 'aZ09');
			$amountofpayment = price2num(GETPOST('amount', 'alphanohtml'));
            $now = dol_now();
            $error = 0;
            $creditnote=$invoice;
            $placeid = $creditnote->id;
            $term = empty($_SESSION["takeposterminal"]) ? 1 : $_SESSION["takeposterminal"];
			$paycode = $pay;
			$accountid = '';
            if ($pay == 'LIQ') {
                $paycode = 'LIQ'; // For backward compatibility
                $accountid = 'CASHDESK_ID_BANKACCOUNT_CASH'.$_SESSION["takeposterminal"];

            }
            if ($pay == 'CB') {
                $paycode = 'CB'; // For backward compatibility
                $accountid ='CASHDESK_ID_BANKACCOUNT_CB'.$_SESSION["takeposterminal"];
            }
            if ($pay == 'CHQ') {
                $paycode = 'CHQ'; // For backward compatibility
                $accountid ='CASHDESK_ID_BANKACCOUNT_CHEQUE'.$_SESSION["takeposterminal"];
            }
            // Retrieve paiementid
            $paiementid = 0;
            if ($paycode) {
                $sql = "SELECT id FROM ".MAIN_DB_PREFIX."c_paiement";
                $sql .= " WHERE entity IN (".getEntity('c_paiement').")";
                $sql .= " AND code = '".$db->escape($paycode)."'";
                $resql = $db->query($sql);
                if ($resql) {
                    $obj = $db->fetch_object($resql);
                    if ($obj) {
                        $paiementid = $obj->id;
                    }
				}
			}
			if ($paiementid <= 0) {
				setEventMessages($langs->trans('ErrorBadValueForParameter', 'pay'), null, 'errors');
				$error++;
			}
			$db->begin();

            $thirdparty = new Societe($db);
            if ($socid > 0) {
                $thirdparty->fetch($socid);
            }

            $multicurrency_code = array();
            $multicurrency_tx = array();
            $accountid = getDolGlobalInt($accountid);


            if (isModEnabled("bank")) {
                // If the bank module is active, an account is required to input a payment
                if ($accountid <= 0) {
                    setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentities('AccountToCredit')), null, 'errors');
                    $error++;
                }
            }
            $remaintopay = ($creditnote->getRemainToPay()) * -1;

			if ($amountofpayment == 0) {
				$amountofpayment = $remaintopay;
			}
			if ($amountofpayment < 0 || $amountofpayment > $remaintopay) {
				setEventMessages($langs->trans('ErrorPaymentAmountIsHigherThanInvoiceAmount'), null, 'errors');
				$error++;
			}
			$amounts = array($creditnote->id => -$amountofpayment);
            $multicurrency_amounts = $amounts;
            // Creation of payment line
            $paiement = new Paiement($db);
            $paiement->datepaye = $now;
            $paiement->amounts = $amounts; // Array with all payments dispatching with invoice id
            $paiement->multicurrency_amounts = $multicurrency_amounts; // Array with all payments dispatching
            $paiement->multicurrency_code = $multicurrency_code; // Array with all currency of payments dispatching
            $paiement->multicurrency_tx = $multicurrency_tx; // Array with all currency tx of payments dispatching
            $paiement->paiementid = $paiementid;
            $paiement->num_payment = $creditnote->ref;
            $paiement->note_private = GETPOST('comment', 'alpha');
            $paiement->fk_account = $accountid;

            if (!$error) {
                // Create payment and update this->multicurrency_amounts if this->amounts filled or
                // this->amounts if this->multicurrency_amounts filled.
                // This also set ->amount and ->multicurrency_amount
                $paiement_id = $paiement->create($user, (GETPOST('closepaidinvoices') == 'on' ? 1 : 0), $thirdparty); // This include closing invoices and regenerating documents
                if ($paiement_id < 0) {
                    setEventMessages($paiement->error, $paiement->errors, 'errors');
                    $error++;
                }
            }
            if (!$error) {
                $label = '(CustomerInvoicePayment)';
                if (GETPOST('type') == Facture::TYPE_CREDIT_NOTE) {
                    $label = '(CustomerInvoicePaymentBack)'; // Refund of a credit note
                }

                $result = $paiement->addPaymentToBank($user, 'payment', $label, $accountid, GETPOST('chqemetteur'), GETPOST('chqbank'));
                if ($result < 0) {
                    setEventMessages($paiement->error, $paiement->errors, 'errors');
                    $error++;
                }
            }

            if (!$error) {
                $db->commit();
            } else {
                $db->rollback();
            }

			$remaintopay = $creditnote->getRemainToPay();
			if (!$error && abs((float) $remaintopay) < 0.00001) {
				$result = $creditnote->setPaid($user);
				if ($result < 0) {
					setEventMessages($creditnote->error, $creditnote->errors, 'errors');
				}
            }
            $invoice = new Facture($db);
            $invoice->fetch($placeid);
            $sectionwithinvoicelink = '';
            if ($user->hasRight('takepos', 'run')) {
                $sectionwithinvoicelink .= '<!-- Section with invoice link -->'."\n";
                $sectionwithinvoicelink .= '<span style="font-size:120%;" class="center">';
                $sectionwithinvoicelink .= $invoice->getNomUrl(1, '', 0, 0, '', 0, 0, -1, '_backoffice')." - ";
                $remaintopay = $invoice->getRemainToPay()*-1;
                if ($remaintopay > 0 && $action== 'valid') {
                    $sectionwithinvoicelink .= $langs->trans('RemainToPay').': <span class="amountremaintopay" style="font-size: unset">'.price($remaintopay, 1, $langs, 1, -1, -1, $conf->currency).'</span>';
                } else {
                    if ($invoice->paye) {
                        $sectionwithinvoicelink .= '<span class="amountpaymentcomplete" style="font-size: unset">'.$langs->trans("BillStatusPaidBackOrConverted").'</span>';
                    } else {
                        $sectionwithinvoicelink .= $langs->trans('BillShortStatusValidated');
                    }
                }

                $sectionwithinvoicelink .= '</span><br>';
                if (getDolGlobalInt('TAKEPOS_PRINT_INVOICE_DOC_INSTEAD_OF_RECEIPT')) {
                    $sectionwithinvoicelink .= ' <a target="_blank" class="button" href="' . DOL_URL_ROOT . '/document.php?token=' . newToken() . '&modulepart=facture&file=' . $invoice->ref . '/' . $invoice->ref . '.pdf">Invoice</a>';
                } elseif (getDolGlobalString('TAKEPOS_PRINT_METHOD') == "takeposconnector") {
                    if (getDolGlobalString('TAKEPOS_PRINT_SERVER') && filter_var($conf->global->TAKEPOS_PRINT_SERVER, FILTER_VALIDATE_URL) == true) {
                        $sectionwithinvoicelink .= ' <button id="buttonprint" type="button" onclick="TakeposConnector('.$placeid.')">'.$langs->trans('PrintTicket').'</button>';
                    } else {
                        $sectionwithinvoicelink .= ' <button id="buttonprint" type="button" onclick="TakeposPrinting('.$placeid.')">'.$langs->trans('PrintTicket').'</button>';
                    }
                } elseif ((isModEnabled('receiptprinter') && getDolGlobalInt('TAKEPOS_PRINTER_TO_USE'.$term) > 0) || getDolGlobalString('TAKEPOS_PRINT_METHOD') == "receiptprinter") {
                    $sectionwithinvoicelink .= ' <button id="buttonprint" type="button" onclick="DolibarrTakeposPrinting('.$placeid.')">'.$langs->trans('PrintTicket').'</button>';
                } else {
                    $sectionwithinvoicelink .= ' <button id="buttonprint" type="button" onclick="Print('.$placeid.')">'.$langs->trans('PrintTicket').'</button>';
                    if (getDolGlobalString('TAKEPOS_PRINT_WITHOUT_DETAILS')) {
                        $sectionwithinvoicelink .= ' <button id="buttonprint" type="button" onclick="PrintBox('.$placeid.', \'without_details\')">'.$langs->trans('PrintWithoutDetails').'</button>';
                    }
                    if (getDolGlobalString('TAKEPOS_GIFT_RECEIPT')) {
                        $sectionwithinvoicelink .= ' <button id="buttonprint" type="button" onclick="Print('.$placeid.', 1)">'.$langs->trans('GiftReceipt').'</button>';
                    }
                }
                if (getDolGlobalString('TAKEPOS_EMAIL_TEMPLATE_INVOICE') && getDolGlobalInt('TAKEPOS_EMAIL_TEMPLATE_INVOICE') > 0) {
                    $sectionwithinvoicelink .= ' <button id="buttonsend" type="button" onclick="SendTicket('.$placeid.')">'.$langs->trans('SendTicket').'</button>';
                }

                if ($remaintopay <= 0 && getDolGlobalString('TAKEPOS_AUTO_PRINT_TICKETS') && $action != "history") {
                    $sectionwithinvoicelink .= '<script type="text/javascript">$("#buttonprint").click();</script>';
                }
            }
			$this->resprints=$sectionwithinvoicelink;
			$object=$invoice;
			$this->printButtonScript($placeid);
			return 1;
			}
        }


	}


	/**
	 * Overloading the doMassActions function : replacing the parent's function with the one below
	 *
	 * @param   array           $parameters     Hook metadatas (context, etc...)
	 * @param   CommonObject    $object         The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
	 * @param   string          $action         Current action (if set). Generally create or edit or null
	 * @param   HookManager     $hookmanager    Hook manager propagated to allow calling another hook
	 * @return  int                             Return integer < 0 on error, 0 on success, 1 to replace standard code
	 */
	public function doMassActions($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $user, $langs;

		$error = 0; // Error counter

		/* print_r($parameters); print_r($object); echo "action: " . $action; */
		if (in_array($parameters['currentcontext'], array('somecontext1', 'somecontext2'))) {		// do something only for the context 'somecontext1' or 'somecontext2'
			foreach ($parameters['toselect'] as $objectid) {
				// Do action on each object id
			}
		}

		if (!$error) {
			$this->results = array('myreturn' => 999);
			$this->resprints = 'A text to show';
			return 0; // or return 1 to replace standard code
		} else {
			$this->errors[] = 'Error message';
			return -1;
		}
	}


	/**
	 * Overloading the addMoreMassActions function : replacing the parent's function with the one below
	 *
	 * @param   array           $parameters     Hook metadatas (context, etc...)
	 * @param   CommonObject    $object         The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
	 * @param   string          $action         Current action (if set). Generally create or edit or null
	 * @param   HookManager     $hookmanager    Hook manager propagated to allow calling another hook
	 * @return  int                             Return integer < 0 on error, 0 on success, 1 to replace standard code
	 */
	public function addMoreMassActions($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $user, $langs;

		$error = 0; // Error counter
		$disabled = 1;

		/* print_r($parameters); print_r($object); echo "action: " . $action; */
		if (in_array($parameters['currentcontext'], array('somecontext1', 'somecontext2'))) {		// do something only for the context 'somecontext1' or 'somecontext2'
			$this->resprints = '<option value="0"'.($disabled ? ' disabled="disabled"' : '').'>'.$langs->trans("PartialreturnsMassAction").'</option>';
		}

		if (!$error) {
			return 0; // or return 1 to replace standard code
		} else {
			$this->errors[] = 'Error message';
			return -1;
		}
	}



	/**
	 * Execute action
	 *
	 * @param	array	$parameters     Array of parameters
	 * @param   Object	$object		   	Object output on PDF
	 * @param   string	$action     	'add', 'update', 'view'
	 * @return  int 		        	Return integer <0 if KO,
	 *                          		=0 if OK but we want to process standard actions too,
	 *  	                            >0 if OK and we want to replace standard actions.
	 */
	public function beforePDFCreation($parameters, &$object, &$action)
	{
		global $conf, $user, $langs;
		global $hookmanager;

		$outputlangs = $langs;

		$ret = 0;
		$deltemp = array();
		dol_syslog(get_class($this).'::executeHooks action='.$action);

		/* print_r($parameters); print_r($object); echo "action: " . $action; */
		if (in_array($parameters['currentcontext'], array('somecontext1', 'somecontext2'))) {		// do something only for the context 'somecontext1' or 'somecontext2'
		}

		return $ret;
	}

	/**
	 * Execute action
	 *
	 * @param	array	$parameters     Array of parameters
	 * @param   Object	$pdfhandler     PDF builder handler
	 * @param   string	$action         'add', 'update', 'view'
	 * @return  int 		            Return integer <0 if KO,
	 *                                  =0 if OK but we want to process standard actions too,
	 *                                  >0 if OK and we want to replace standard actions.
	 */
	public function afterPDFCreation($parameters, &$pdfhandler, &$action)
	{
		global $conf, $user, $langs;
		global $hookmanager;

		$outputlangs = $langs;

		$ret = 0;
		$deltemp = array();
		dol_syslog(get_class($this).'::executeHooks action='.$action);

		/* print_r($parameters); print_r($object); echo "action: " . $action; */
		if (in_array($parameters['currentcontext'], array('somecontext1', 'somecontext2'))) {
			// do something only for the context 'somecontext1' or 'somecontext2'
		}

		return $ret;
	}



	/**
	 * Overloading the loadDataForCustomReports function : returns data to complete the customreport tool
	 *
	 * @param   array           $parameters     Hook metadatas (context, etc...)
	 * @param   string          $action         Current action (if set). Generally create or edit or null
	 * @param   HookManager     $hookmanager    Hook manager propagated to allow calling another hook
	 * @return  int                             Return integer < 0 on error, 0 on success, 1 to replace standard code
	 */
	public function loadDataForCustomReports($parameters, &$action, $hookmanager)
	{
		global $langs;

		$langs->load("partialreturns@partialreturns");

		$this->results = array();

		$head = array();
		$h = 0;

		if ($parameters['tabfamily'] == 'partialreturns') {
			$head[$h][0] = dol_buildpath('/module/index.php', 1);
			$head[$h][1] = $langs->trans("Home");
			$head[$h][2] = 'home';
			$h++;

			$this->results['title'] = $langs->trans("Partialreturns");
			$this->results['picto'] = 'partialreturns@partialreturns';
		}

		$head[$h][0] = 'customreports.php?objecttype='.$parameters['objecttype'].(empty($parameters['tabfamily']) ? '' : '&tabfamily='.$parameters['tabfamily']);
		$head[$h][1] = $langs->trans("CustomReports");
		$head[$h][2] = 'customreports';

		$this->results['head'] = $head;

		$arrayoftypes = array();
		//$arrayoftypes['partialreturns_myobject'] = array('label' => 'MyObject', 'picto'=>'myobject@partialreturns', 'ObjectClassName' => 'MyObject', 'enabled' => isModEnabled('partialreturns'), 'ClassPath' => "/partialreturns/class/myobject.class.php", 'langs'=>'partialreturns@partialreturns')

		$this->results['arrayoftype'] = $arrayoftypes;

		return 0;
	}



	/**
	 * Overloading the restrictedArea function : check permission on an object
	 *
	 * @param   array           $parameters     Hook metadatas (context, etc...)
	 * @param   string          $action         Current action (if set). Generally create or edit or null
	 * @param   HookManager     $hookmanager    Hook manager propagated to allow calling another hook
	 * @return  int 		      			  	Return integer <0 if KO,
	 *                          				=0 if OK but we want to process standard actions too,
	 *  	                            		>0 if OK and we want to replace standard actions.
	 */
	public function restrictedArea($parameters, &$action, $hookmanager)
	{
		global $user;

		if ($parameters['features'] == 'myobject') {
			if ($user->hasRight('partialreturns', 'myobject', 'read')) {
				$this->results['result'] = 1;
				return 1;
			} else {
				$this->results['result'] = 0;
				return 1;
			}
		}

		return 0;
	}

	/**
	 * Execute action completeTabsHead
	 *
	 * @param   array           $parameters     Array of parameters
	 * @param   CommonObject    $object         The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
	 * @param   string          $action         'add', 'update', 'view'
	 * @param   Hookmanager     $hookmanager    hookmanager
	 * @return  int                             Return integer <0 if KO,
	 *                                          =0 if OK but we want to process standard actions too,
	 *                                          >0 if OK and we want to replace standard actions.
	 */
	public function completeTabsHead(&$parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $conf, $user;

		if (!isset($parameters['object']->element)) {
			return 0;
		}
		if ($parameters['mode'] == 'remove') {
			// used to make some tabs removed
			return 0;
		} elseif ($parameters['mode'] == 'add') {
			$langs->load('partialreturns@partialreturns');
			// used when we want to add some tabs
			$counter = count($parameters['head']);
			$element = $parameters['object']->element;
			$id = $parameters['object']->id;
			// verifier le type d'onglet comme member_stats où ça ne doit pas apparaitre
			// if (in_array($element, ['societe', 'member', 'contrat', 'fichinter', 'project', 'propal', 'commande', 'facture', 'order_supplier', 'invoice_supplier'])) {
			if (in_array($element, ['context1', 'context2'])) {
				$datacount = 0;

				$parameters['head'][$counter][0] = dol_buildpath('/partialreturns/partialreturns_tab.php', 1) . '?id=' . $id . '&amp;module='.$element;
				$parameters['head'][$counter][1] = $langs->trans('PartialreturnsTab');
				if ($datacount > 0) {
					$parameters['head'][$counter][1] .= '<span class="badge marginleftonlyshort">' . $datacount . '</span>';
				}
				$parameters['head'][$counter][2] = 'partialreturnsemails';
				$counter++;
			}
			if ($counter > 0 && (int) DOL_VERSION < 14) {
				$this->results = $parameters['head'];
				// return 1 to replace standard code
				return 1;
			} else {
				// en V14 et + $parameters['head'] est modifiable par référence
				return 0;
			}
		} else {
			// Bad value for $parameters['mode']
			return -1;
		}
	}

	/**
	 * Execute action showTakePosInvoiceLine
	 *
	 * @param   array           $parameters     Array of parameters
	 * @param   CommonObject    $object         The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
	 * @param   string          $action         'add', 'update', 'view'
	 * @param   Hookmanager     $hookmanager    hookmanager
	 * @return  int                             Return integer <0 if KO,
	 *                                          =0 if OK but we want to process standard actions too,
	 *                                          >0 if OK and we want to replace standard actions.
	 */
	public function showTakePosInvoiceLine(&$parameters, &$object, &$action, $hookmanager)
	{
		global $db,$langs, $conf, $user,$mysoc;
        $invoice=$object;
        $line=$parameters['line'];
        $htmlsupplements=$parameters['htmlsupplements'];
        $tooltiptext=$parameters['tooltiptext'];
        $form=$parameters['form'];
        if ($line->fk_parent_line != false) {
            $htmlsupplements[$line->fk_parent_line] .= '<tr class="drag drop oddeven posinvoiceline';
            if ($line->special_code == "4") {
                $htmlsupplements[$line->fk_parent_line] .= ' order';
            }
            $htmlsupplements[$line->fk_parent_line] .= '" id="'.$line->id.'"';
            if ($line->special_code == "4") {
                $htmlsupplements[$line->fk_parent_line] .= ' title="'.dol_escape_htmltag($langs->trans("AlreadyPrinted")).'"';
            }
            $htmlsupplements[$line->fk_parent_line] .= '>';
            $htmlsupplements[$line->fk_parent_line] .= '<td class="left">';
            $htmlsupplements[$line->fk_parent_line] .= img_picto('', 'rightarrow');
            if ($line->product_label) {
                $htmlsupplements[$line->fk_parent_line] .= $line->product_label;
            }
            if ($line->product_label && $line->desc) {
                $htmlsupplements[$line->fk_parent_line] .= '<br>';
            }
            if ($line->product_label != $line->desc) {
                $firstline = dolGetFirstLineOfText($line->desc);
                if ($firstline != $line->desc) {
                    $htmlsupplements[$line->fk_parent_line] .= $form->textwithpicto(dolGetFirstLineOfText($line->desc), $line->desc);
                } else {
                    $htmlsupplements[$line->fk_parent_line] .= $line->desc;
                }
            }
            $htmlsupplements[$line->fk_parent_line] .= '</td>';

            // complete line by hook
            $parameters=array('line' => $line);
            $reshook=$hookmanager->executeHooks('completeTakePosInvoiceParentLine', $parameters, $invoice, $action);    // Note that $action and $object may have been modified by some hooks
            if ($reshook < 0) {
                setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
            }
            $htmlsupplements[$line->fk_parent_line] .= $hookmanager->resPrint;

            if (empty($_SESSION["basiclayout"]) || $_SESSION["basiclayout"] != 1) {
                $htmlsupplements[$line->fk_parent_line] .= '<td class="right">'.vatrate($line->remise_percent, true).'</td>';
                $htmlsupplements[$line->fk_parent_line] .= '<td class="right">'.$line->qty.'</td>';
                $htmlsupplements[$line->fk_parent_line] .= '<td class="right">'.price($line->total_ttc).'</td>';
            }
            $htmlsupplements[$line->fk_parent_line] .= '</tr>'."\n";
            return;
        }
        $htmlforlines = '';

        $htmlforlines .= '<tr class="drag drop oddeven posinvoiceline';
        if ($line->special_code == "4") {
            $htmlforlines .= ' order';
        }
        $htmlforlines .= '" id="'.$line->id.'"';
        if ($line->special_code == "4") {
            $htmlforlines .= ' title="'.dol_escape_htmltag($langs->trans("AlreadyPrinted")).'"';
        }
        $htmlforlines .= '>';
        $htmlforlines .= '<td class="left">';
        if (!empty($_SESSION["basiclayout"]) && $_SESSION["basiclayout"] == 1) {
            $htmlforlines .= '<span class="phoneqty">'.$line->qty."</span> x ";
        }
        if (isset($line->product_type)) {
            if (empty($line->product_type)) {
                $htmlforlines .= img_object('', 'product').' ';
            } else {
                $htmlforlines .= img_object('', 'service').' ';
            }
        }
        if (!getDolGlobalString('TAKEPOS_SHOW_N_FIRST_LINES')) {
            $tooltiptext = '';
            if ($line->product_ref) {
                $tooltiptext .= '<b>'.$langs->trans("Ref").'</b> : '.$line->product_ref.'<br>';
                $tooltiptext .= '<b>'.$langs->trans("Label").'</b> : '.$line->product_label.'<br>';
                if (!empty($line->batch)) {
                    $tooltiptext .= '<br><b>'.$langs->trans("LotSerial").'</b> : '.$line->batch.'<br>';
                }
                if (!empty($line->fk_warehouse)) {
                    $tooltiptext .= '<b>'.$langs->trans("Warehouse").'</b> : '.$line->fk_warehouse.'<br>';
                }
                if ($line->product_label != $line->desc) {
                    if ($line->desc) {
                        $tooltiptext .= '<br>';
                    }
                    $tooltiptext .= $line->desc;
                }
            }
            if (getDolGlobalInt('TAKEPOS_SHOW_PRODUCT_REFERENCE') == 1) {
                $htmlforlines .= $form->textwithpicto($line->product_label ? '<b>' . $line->product_ref . '</b> - ' . $line->product_label : dolGetFirstLineOfText($line->desc, 1), $tooltiptext);
            } elseif (getDolGlobalInt('TAKEPOS_SHOW_PRODUCT_REFERENCE') == 2) {
                $htmlforlines .= $form->textwithpicto($line->product_ref ? '<b>'.$line->product_ref.'<b>' : dolGetFirstLineOfText($line->desc, 1), $tooltiptext);
            } else {
                $htmlforlines .= $form->textwithpicto($line->product_label ? $line->product_label : ($line->product_ref ? $line->product_ref : dolGetFirstLineOfText($line->desc, 1)), $tooltiptext);
            }
        } else {
            if ($line->product_label) {
                $htmlforlines .= $line->product_label;
            }
            if (!empty($line->batch)) {
                $tooltiptext .= '<br><b>'.$langs->trans("LotSerial").'</b> : '.$line->batch.'<br>';
            }
            if (!empty($line->fk_warehouse)) {
                $tooltiptext .= '<b>'.$langs->trans("Warehouse").'</b> : '.$line->fk_warehouse.'<br>';
            }

            if ($line->product_label != $line->desc) {
                if ($line->product_label && $line->desc) {
                    $htmlforlines .= '<br>';
                }
                $firstline = dolGetFirstLineOfText($line->desc, $conf->global->TAKEPOS_SHOW_N_FIRST_LINES);
                if ($firstline != $line->desc) {
                    $htmlforlines .= $form->textwithpicto(dolGetFirstLineOfText($line->desc), $line->desc);
                } else {
                    $htmlforlines .= $line->desc;
                }
            }
        }
        if (!empty($line->array_options['options_order_notes'])) {
            $htmlforlines .= "<br>(".$line->array_options['options_order_notes'].")";
        }
        if (!empty($_SESSION["basiclayout"]) && $_SESSION["basiclayout"] == 1) {
            $htmlforlines .= '</td><td class="right phonetable"><button type="button" onclick="SetQty(place, '.$line->rowid.', '.($line->qty - 1).');" class="publicphonebutton2 phonered">-</button>&nbsp;&nbsp;<button type="button" onclick="SetQty(place, '.$line->rowid.', '.($line->qty + 1).');" class="publicphonebutton2 phonegreen">+</button>';
        }
        if (empty($_SESSION["basiclayout"]) || $_SESSION["basiclayout"] != 1) {
            $moreinfo = '';
            $moreinfo .= $langs->transcountry("TotalHT", $mysoc->country_code).': '.price($line->total_ht);
            if ($line->vat_src_code) {
                $moreinfo .= '<br>'.$langs->trans("VATCode").': '.$line->vat_src_code;
            }
            $moreinfo .= '<br>'.$langs->transcountry("TotalVAT", $mysoc->country_code).': '.price($line->total_tva);
            $moreinfo .= '<br>'.$langs->transcountry("TotalLT1", $mysoc->country_code).': '.price($line->total_localtax1);
            $moreinfo .= '<br>'.$langs->transcountry("TotalLT2", $mysoc->country_code).': '.price($line->total_localtax2);
            $moreinfo .= '<hr>';
            $moreinfo .= $langs->transcountry("TotalTTC", $mysoc->country_code).': '.price($line->total_ttc);
            //$moreinfo .= $langs->trans("TotalHT").': '.$line->total_ht;
            if ($line->date_start || $line->date_end) {
                $htmlforlines .= '<br><div class="clearboth nowraponall">'.get_date_range($line->date_start, $line->date_end).'</div>';
            }
            $htmlforlines .= '</td>';

            // complete line by hook
            $parameters=array('line' => $line);
            $reshook=$hookmanager->executeHooks('completeTakePosInvoiceLine', $parameters, $invoice, $action);    // Note that $action and $object may have been modified by some hooks
            if ($reshook < 0) {
                setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
            }
            $htmlforlines .= $hookmanager->resPrint;

            $htmlforlines .= '<td class="right">'.vatrate($line->remise_percent, true).'</td>';
            $htmlforlines .= '<td class="right">';
            if (isModEnabled('stock') && $user->hasRight('stock', 'mouvement', 'lire')) {
                $constantforkey = 'CASHDESK_ID_WAREHOUSE'.$_SESSION["takeposterminal"];
                if (getDolGlobalString($constantforkey) && $line->fk_product > 0 && !getDolGlobalString('TAKEPOS_HIDE_STOCK_ON_LINE')) {
                    $sql = "SELECT e.rowid, e.ref, e.lieu, e.fk_parent, e.statut, ps.reel, ps.rowid as product_stock_id, p.pmp";
                    $sql .= " FROM ".MAIN_DB_PREFIX."entrepot as e,";
                    $sql .= " ".MAIN_DB_PREFIX."product_stock as ps";
                    $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."product as p ON p.rowid = ps.fk_product";
                    $sql .= " WHERE ps.reel != 0";
                    $sql .= " AND ps.fk_entrepot = ".((int) getDolGlobalString($constantforkey));
                    $sql .= " AND e.entity IN (".getEntity('stock').")";
                    $sql .= " AND ps.fk_product = ".((int) $line->fk_product);
                    $resql = $db->query($sql);
                    if ($resql) {
                        $obj = $db->fetch_object($resql);
                        if ($obj) {
                            $stock_real = price2num($obj->reel, 'MS');
                        } else {
                            $stock_real = 0;
                        }
                        if($invoice->type==Facture::TYPE_STANDARD && $invoice->status!=0 && $action!='creditnote' ) {
							$select= '<select id="qty['.$line->id.']">';
							for ($i = $line->qty; $i >= 0; $i--) {
                                $select .= "<option value='$i' ><h1>$i</h1></option>";
                            }
                            $select .= '</select>';
                            $htmlforlines .= $select;

                        } elseif ($action=='creditnote'){
							$select= '<select id="qty['.$line->id.']" hidden>';
								for ($i = $line->qty; $i >= 0; $i--) {
									$select .= "<option value='$i' ><h1>$i</h1></option>";
								}
								$select .= '</select>';
								$htmlforlines .=$select;
							$htmlforlines .= $line->qty;
						}else $htmlforlines .= $line->qty;
                        if ($line->qty && $line->qty > $stock_real) {
                            $htmlforlines .= '<span style="color: var(--amountremaintopaycolor)">';
                        }
                        $htmlforlines .= ' <span class="posstocktoolow">('.$langs->trans("Stock").' '.$stock_real.')</span>';
                        if ($line->qty && $line->qty > $stock_real) {
                            $htmlforlines .= "</span>";
                        }
                    } else {
                        dol_print_error($db);
                    }
                } else {
                    $htmlforlines .= $line->qty;
                }
            } else {
                $htmlforlines .= $line->qty;
            }

            $htmlforlines .= '</td>';
            if (getDolGlobalInt('TAKEPOS_SHOW_HT')) {
                $htmlforlines .= '<td class="right classfortooltip" title="'.$moreinfo.'">';
                $htmlforlines .= price($line->total_ht, 1, '', 1, -1, -1, $conf->currency);
                if (isModEnabled('multicurrency') && !empty($_SESSION["theposcustomercurrency"]) && $conf->currency != $_SESSION["theposcustomercurrency"]) {
                    //Only show customer currency if multicurrency module is enabled, if currency selected and if this currency selected is not the same as main currency
                    include_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
                    $multicurrency = new MultiCurrency($db);
                    $multicurrency->fetch(0, $_SESSION["theposcustomercurrency"]);
                    $htmlforlines .= '<br><span id="linecolht-span-total" style="font-size:0.9em; font-style:italic;">('.price($line->total_ht * $multicurrency->rate->rate).' '.$_SESSION["theposcustomercurrency"].')</span>';
                }
                $htmlforlines .= '</td>';
            }
            $htmlforlines .= '<td class="right classfortooltip" title="'.$moreinfo.'">';
            $htmlforlines .= price($line->total_ttc, 1, '', 1, -1, -1, $conf->currency);
            if (isModEnabled('multicurrency') && !empty($_SESSION["theposcustomercurrency"]) && $conf->currency != $_SESSION["theposcustomercurrency"]) {
                //Only show customer currency if multicurrency module is enabled, if currency selected and if this currency selected is not the same as main currency
                include_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
                $multicurrency = new MultiCurrency($db);
                $multicurrency->fetch(0, $_SESSION["theposcustomercurrency"]);
                $htmlforlines .= '<br><span id="linecolht-span-total" style="font-size:0.9em; font-style:italic;">('.price($line->total_ttc * $multicurrency->rate->rate).' '.$_SESSION["theposcustomercurrency"].')</span>';
            }
            $htmlforlines .= '</td>';
        }
        $htmlforlines .= '</tr>'."\n";
        $htmlforlines .= empty($htmlsupplements[$line->id]) ? '' : $htmlsupplements[$line->id];

        print $htmlforlines;
        return 1;
	}

    /**
     * Execute action paramsForCreditNote
     *
     * @param   array           $parameters     Array of parameters
     * @param   CommonObject    $object         The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
     * @param   string          $action         'add', 'update', 'view'
     * @param   Hookmanager     $hookmanager    hookmanager
     * @return  int                             Return integer <0 if KO,
     *                                          =0 if OK but we want to process standard actions too,
     *                                          >0 if OK and we want to replace standard actions.
     */
    /**
     * Dolibarr 24.0.3 core patch (corechange/patch-24.0.3.diff): replace the quantity cell of a TakePOS line
     * by a selector of the quantity to return, instead of overriding the whole line rendering.
     *
     * @param   array           $parameters     Hook parameters ('line')
     * @param   Facture         $object         Invoice displayed
     * @param   string          $action         Current action
     * @param   HookManager     $hookmanager    Hook manager
     * @return  int                             1 to replace the quantity, 0 to keep it
     */
    public function printTakePosInvoiceLineQty(&$parameters, &$object, &$action, $hookmanager)
    {
        $line = $parameters['line'] ?? null;
        if (!is_object($line) || !is_object($object) || empty($line->id) || !empty($line->fk_parent_line)) {
            return 0;
        }
        $editable = ((int) $object->type === Facture::TYPE_STANDARD && (int) $object->status !== Facture::STATUS_DRAFT && $action !== 'creditnote');
        if (!$editable && $action !== 'creditnote') {
            return 0;
        }
        $select = '<select id="qty['.((int) $line->id).']"'.($editable ? '' : ' hidden').'>';
        for ($i = (int) $line->qty; $i >= 0; $i--) {
            $select .= '<option value="'.$i.'">'.$i.'</option>';
        }
        $select .= '</select>';
        $this->resprints = $select.($editable ? '' : dol_escape_htmltag((string) $line->qty));
        return 1;
    }

    public function paramsForCreditNote(&$parameters, &$object, &$action, $hookmanager)
    {
        global $langs, $conf, $user;
        echo '
    creditNoteParams = Array.from(document.querySelectorAll("select[id^=\'qty[\']"))
        .map(select => `${select.id}=${select.value}`)
        .join("&");
    creditNoteParams = creditNoteParams ? `&${creditNoteParams}` : "";
    console.log(creditNoteParams);
    ';
    }
	public function paramsForCloseBill(&$parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $conf, $user;
		$object;
		echo '
    closeBillParams = Array.from(document.querySelectorAll("select[id^=\'qty[\']"))
        .map(select => `${select.id}=${select.value}`)
        .join("&");
    closeBillParams = closeBillParams ? `&${closeBillParams}` : "";
      // Then add the button type
    var paymentBtn = $(".actionbutton").filter(function() {
        return $(this).attr("onclick") && $(this).attr("onclick").indexOf("CloseBill") !== -1;
    });
    if (paymentBtn.length) {
        var buttonType = paymentBtn.find(".trunc div").text().trim();
        closeBillParams += `&buttontype=${buttonType}`;
    }
    console.log(closeBillParams);
    ';
	}
	public function paramsForValidatePayment(&$parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $conf, $user;
		if (GETPOST('qty', 'array')) {
			$qty = GETPOST('qty', 'array');
			$buttontype = GETPOST('buttontype', 'alphanohtml');
			echo 'let qty = ' . json_encode($qty) . ';
				validatePaymentParams = Object.entries(qty)
				.map(([key, value]) => `qty[${key}]=${value}`)
				.join("&");

				validatePaymentParams = validatePaymentParams ? `&${validatePaymentParams}` : "";
				validatePaymentParams += `&buttontype='.$buttontype.'`;

				console.log(validatePaymentParams);';
		}
	}
	public function payActions(&$parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $conf, $user, $db;
		$invoiceid = GETPOSTINT('invoiceid');
		$invoice = new Facture($db);
		if ($invoiceid <= 0 || $invoice->fetch($invoiceid) <= 0) {
			return 0;
		}
        if ( $invoice->type ==  Facture::TYPE_CREDIT_NOTE){
            include_once 'refund.php';
            return 1;
        }else{
            return 0;
        }
    }

}
