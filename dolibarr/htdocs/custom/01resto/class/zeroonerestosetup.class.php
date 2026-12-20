<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

require_once __DIR__.'/zeroonerestopurchasetax.class.php';

/** Apply the restaurant preset using Dolibarr's supported module API. */
class ZeroOneRestoSetup
{
    private $db;
    /** @var ZeroOneRestoPurchaseTax|object Purchase-side tax removal. */
    private $purchaseTax;

    public function __construct($db, $purchaseTax = null)
    {
        $this->db = $db;
        $this->purchaseTax = $purchaseTax ?: new ZeroOneRestoPurchaseTax($db);
    }

    public static function modules()
    {
        $modules = array(
            'modSociete' => 'RestoThirdparties',
            'modProduct' => 'RestoProducts',
            'modService' => 'RestoServices',
            'modCategorie' => 'RestoCategories',
            'modStock' => 'RestoStock',
            'modBanque' => 'RestoBank',
            'modFacture' => 'RestoInvoices',
            'modCommande' => 'RestoOrders',
        );
        // Dolibarr can use either its combined supplier module or the split modules.
        if (getDolGlobalInt('MAIN_USE_NEW_SUPPLIERMOD')) {
            $modules['modSupplierOrder'] = 'RestoSupplierOrders';
            $modules['modSupplierInvoice'] = 'RestoSupplierInvoices';
        } else {
            $modules['modFournisseur'] = 'RestoSuppliers';
        }
        $modules['modTakePos'] = 'RestoTakePOS';
        return $modules;
    }

    public static function enabled($module)
    {
        return (bool) getDolGlobalInt('MAIN_MODULE_'.strtoupper(substr($module, 3)));
    }

    public static function taxSettings()
    {
        return array(
            'FACTURE_TVAOPTION' => '0',
            'FACTURE_LOCAL_TAX1_OPTION' => 'localtax1off',
            'FACTURE_LOCAL_TAX2_OPTION' => 'localtax2off',
            'MAIN_INFO_VALUE_LOCALTAX1' => '0',
            'MAIN_INFO_VALUE_LOCALTAX2' => '0',
            'MAIN_VAT_DEFAULT_IF_AUTODETECT_FAILS' => '0',
            'MAIN_GENERATE_DOCUMENTS_WITHOUT_VAT' => '1',
            'MAIN_GENERATE_DOCUMENTS_WITHOUT_VAT_COLUMN' => '1',
        );
    }

    public static function taxesDisabled()
    {
        foreach (self::taxSettings() as $name => $value) {
            if ((string) getDolGlobalString($name) !== $value) {
                return false;
            }
        }
        // Purchases must have been switched to tax-free as well.
        return getDolGlobalString('ZEROONERESTO_PURCHASE_TAX_BACKUP') !== '';
    }

    /** Independent tax option; keep an entity-local snapshot for reversible toggling. */
    public function setTaxFree($actor, $enabled)
    {
        global $conf;
        if (empty($actor->admin)) {
            throw new RuntimeException('Administrator access required');
        }
        $this->db->begin();
        try {
            $saved = dolibarr_get_const($this->db, 'ZEROONERESTO_TAX_BACKUP', $conf->entity);
            if ($enabled) {
                if ($saved === '') {
                    $snapshot = array();
                    foreach (self::taxSettings() as $name => $value) {
                        $previous = dolibarr_get_const($this->db, $name, $conf->entity);
                        $snapshot[$name] = ($previous === '' ? null : $previous);
                    }
                    $this->writeSetting('ZEROONERESTO_TAX_BACKUP', json_encode($snapshot));
                }
                foreach (self::taxSettings() as $name => $value) {
                    $this->writeSetting($name, $value);
                }
                if (dolibarr_get_const($this->db, 'ZEROONERESTO_PURCHASE_TAX_BACKUP', $conf->entity) === '') {
                    $this->writeSetting('ZEROONERESTO_PURCHASE_TAX_BACKUP', json_encode($this->purchaseTax->disable()));
                }
            } else {
                $purchase = dolibarr_get_const($this->db, 'ZEROONERESTO_PURCHASE_TAX_BACKUP', $conf->entity);
                if ($purchase !== '') {
                    $purchaseSnapshot = json_decode($purchase, true);
                    if (!is_array($purchaseSnapshot)) {
                        throw new RuntimeException('Invalid saved purchase tax configuration');
                    }
                    $this->purchaseTax->restore($purchaseSnapshot);
                    $this->writeSetting('ZEROONERESTO_PURCHASE_TAX_BACKUP', null);
                }
                // v1.1 applied taxes without a snapshot: restore the standard VAT regime.
                $snapshot = ($saved === '' ? array('FACTURE_TVAOPTION' => '1') : json_decode($saved, true));
                if (!is_array($snapshot)) {
                    throw new RuntimeException('Invalid saved tax configuration');
                }
                foreach (self::taxSettings() as $name => $value) {
                    $this->writeSetting($name, $snapshot[$name] ?? null);
                }
                $this->writeSetting('ZEROONERESTO_TAX_BACKUP', null);
            }
            $this->db->commit();
            $conf->setValues($this->db);
            dol_syslog('01Resto tax-free option '.($enabled ? 'enabled' : 'disabled').' by user '.((int) $actor->id).' for entity '.((int) $conf->entity), LOG_INFO);
            return array('errors' => array());
        } catch (Throwable $error) {
            $this->db->rollback();
            $conf->setValues($this->db);
            return array('errors' => array($error->getMessage()));
        }
    }

    private function writeSetting($name, $value)
    {
        global $conf;
        $result = ($value === null)
            ? dolibarr_del_const($this->db, $name, $conf->entity)
            : dolibarr_set_const($this->db, $name, $value, 'chaine', 0, '', $conf->entity);
        if ($result <= 0) {
            throw new RuntimeException($name.': '.$this->db->lasterror());
        }
    }

    public function setSimpleReceipt($actor, $enabled)
    {
        return $this->setOption($actor, 'ZEROONERESTO_SIMPLE_RECEIPT', $enabled);
    }

    public function setTableTransfer($actor, $enabled)
    {
        return $this->setOption($actor, 'ZEROONERESTO_TABLE_TRANSFER', $enabled);
    }

    public function setTableDoubleClick($actor, $enabled)
    {
        return $this->setOption($actor, 'ZEROONERESTO_TABLE_DOUBLECLICK', $enabled);
    }

    public function setCounterToTable($actor, $enabled)
    {
        return $this->setOption($actor, 'ZEROONERESTO_COUNTER_TO_TABLE', $enabled);
    }

    public function setWaiterCopy($actor, $enabled)
    {
        return $this->setOption($actor, 'ZEROONERESTO_WAITER_COPY', $enabled);
    }

    public function setOfflineMenu($actor, $enabled)
    {
        return $this->setOption($actor, 'ZEROONERESTO_QR_OFFLINE', $enabled);
    }

    public function setDashboard($actor, $enabled)
    {
        return $this->setOption($actor, 'ZEROONERESTO_DASHBOARD', $enabled);
    }

    /** @return array<string,string> TakePOS themes: code => translation key ('' = TakePOS standard). */
    public static function posThemes()
    {
        return array('' => 'RestoPosThemeStandard', 'pizzeria' => 'RestoPosThemePizzeria', 'modern' => 'RestoPosThemeModern');
    }

    /** @return string Active TakePOS theme code ('1' from version 1.11.0 means pizzeria). */
    public static function posTheme()
    {
        $value = getDolGlobalString('ZEROONERESTO_TAKEPOS_THEME');
        if ($value === '1') {
            return 'pizzeria';
        }
        return isset(self::posThemes()[$value]) ? $value : '';
    }

    public function setPosTheme($actor, $theme)
    {
        global $conf;
        if (empty($actor->admin)) {
            throw new RuntimeException('Administrator access required');
        }
        if (!isset(self::posThemes()[$theme])) {
            return array('errors' => array('Invalid theme'));
        }
        $this->db->begin();
        try {
            $this->writeSetting('ZEROONERESTO_TAKEPOS_THEME', $theme === '' ? null : $theme);
            $this->db->commit();
            $conf->setValues($this->db);
            return array('errors' => array());
        } catch (Throwable $error) {
            $this->db->rollback();
            $conf->setValues($this->db);
            return array('errors' => array($error->getMessage()));
        }
    }

    public function setSupplementSubcats($actor, $enabled)
    {
        return $this->setOption($actor, 'ZEROONERESTO_SUPPLEMENT_SUBCATS', $enabled);
    }

    public function setServiceClosing($actor, $enabled)
    {
        return $this->setOption($actor, 'ZEROONERESTO_SERVICE_CLOSING', $enabled);
    }

    private function setOption($actor, $name, $enabled)
    {
        global $conf;
        if (empty($actor->admin)) {
            throw new RuntimeException('Administrator access required');
        }
        $this->db->begin();
        try {
            $this->writeSetting($name, $enabled ? '1' : '0');
            $this->db->commit();
            $conf->setValues($this->db);
            return array('errors' => array());
        } catch (Throwable $error) {
            $this->db->rollback();
            $conf->setValues($this->db);
            return array('errors' => array($error->getMessage()));
        }
    }

    /** Return failures explicitly: successful earlier activations remain available for a retry. */
    public function apply($actor)
    {
        global $conf;
        if (empty($actor->admin)) {
            throw new RuntimeException('Administrator access required');
        }
        $report = array('activated' => array(), 'errors' => array());
        foreach (self::modules() as $module => $label) {
            if (self::enabled($module)) {
                continue;
            }
            $result = activateModule($module, 1);
            $conf->setValues($this->db);
            if (!empty($result['errors'])) {
                foreach ($result['errors'] as $error) {
                    $report['errors'][] = $module.': '.$error;
                }
                return $report;
            }
            if (!self::enabled($module)) {
                $report['errors'][] = $module.': activation failed';
                return $report;
            }
            $report['activated'][] = $module;
        }

        // Tax configuration is controlled independently by the tax-free switch.
        $settings = array('TAKEPOS_BAR_RESTAURANT' => '1');
        if (getDolGlobalInt('TAKEPOS_NUM_TERMINALS') < 1) {
            $settings['TAKEPOS_NUM_TERMINALS'] = '1';
        }
        $this->db->begin();
        foreach ($settings as $name => $value) {
            if (dolibarr_set_const($this->db, $name, $value, 'chaine', 0, '', $conf->entity) <= 0) {
                $this->db->rollback();
                $report['errors'][] = $name.': '.$this->db->lasterror();
                $conf->setValues($this->db);
                return $report;
            }
        }
        $this->db->commit();
        $conf->setValues($this->db);
        dol_syslog('01Resto preset applied by user '.((int) $actor->id).' for entity '.((int) $conf->entity), LOG_INFO);
        return $report;
    }
}
