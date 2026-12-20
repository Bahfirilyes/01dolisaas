<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

require_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/** Module descriptor. The visible name is translated as 01Resto. */
class mod01Resto extends DolibarrModules
{
    public function __construct($db)
    {
        $this->db = $db;
        $this->numero = 501901;
        $this->rights_class = '01resto';
        $this->family = 'other';
        $this->module_position = '01';
        $this->name = '01Resto';
        $this->description = 'Configuration Dolibarr pour restaurants, bars et pizzerias';
        $this->version = '1.12.0';
        $this->const_name = 'MAIN_MODULE_01RESTO';
        $this->picto = 'utensils';
        $this->editor_name = '01Resto';
        $this->module_parts = array('hooks' => array('takeposfrontend', 'takeposinvoice', 'takeposproductsearch', 'invoicesuppliercard', 'productcard'), 'triggers' => 1, 'js' => array('/01resto/js/tabletransfer.js.php'), 'css' => array('/01resto/css/takepostheme.css.php'));
        $this->dirs = array();
        $this->config_page_url = array('setup.php@01resto');
        // Installing 01Resto alone must not apply the restaurant preset.
        $this->depends = array();
        $this->requiredby = array();
        $this->conflictwith = array();
        $this->langfiles = array('01resto@01resto');
        $this->phpmin = array(7, 4);
        $this->need_dolibarr_version = array(24, 0);
        $this->const = array();
        $this->tabs = array();
        $this->boxes = array();
        $this->permissions = array();
        $this->rights = array(
            array(50190101, 'Consulter les ventes et statistiques du restaurant', 'r', 0, 'stats', 'read'),
            array(50190103, 'Consulter les fiches de fin de service', 'r', 0, 'closing', 'read'),
            array(50190104, 'Saisir et valider les stocks de fin de service', 'w', 0, 'closing', 'write'),
        );
        $this->menu = array(array(
            'fk_menu'=>0, 'type'=>'top', 'titre'=>'RestoDashboardMenu',
            'prefix'=>img_picto('', 'chart-line', 'class="paddingright pictofixedwidth"'),
            'mainmenu'=>'01resto', 'leftmenu'=>'', 'url'=>'/01resto/index.php',
            'langs'=>'01resto@01resto', 'position'=>110,
            'enabled'=>'isModEnabled("01resto") && (getDolGlobalInt("ZEROONERESTO_DASHBOARD", 1) || (isModEnabled("stock") && getDolGlobalInt("ZEROONERESTO_SERVICE_CLOSING", 1)))',
            'perms'=>'(getDolGlobalInt("ZEROONERESTO_DASHBOARD", 1) && $user->hasRight("01resto", "stats", "read")) || (getDolGlobalInt("ZEROONERESTO_SERVICE_CLOSING", 1) && isModEnabled("stock") && $user->hasRight("01resto", "closing", "read") && $user->hasRight("stock", "lire"))', 'target'=>'', 'user'=>0,
        ));
        $this->menu[]=array(
            'fk_menu'=>'fk_mainmenu=01resto','type'=>'left','titre'=>'RestoDashTitle',
            'mainmenu'=>'01resto','leftmenu'=>'dashboard','url'=>'/01resto/dashboard.php',
            'langs'=>'01resto@01resto','position'=>10,'enabled'=>'isModEnabled("01resto") && getDolGlobalInt("ZEROONERESTO_DASHBOARD",1)',
            'perms'=>'$user->hasRight("01resto","stats","read")','target'=>'','user'=>0,
        );
        $this->menu[]=array(
            'fk_menu'=>'fk_mainmenu=01resto','type'=>'left','titre'=>'RestoClosingTitle',
            'mainmenu'=>'01resto','leftmenu'=>'serviceclosing','url'=>'/01resto/serviceclosing.php',
            'langs'=>'01resto@01resto','position'=>20,'enabled'=>'isModEnabled("01resto") && isModEnabled("stock") && getDolGlobalInt("ZEROONERESTO_SERVICE_CLOSING",1)',
            'perms'=>'$user->hasRight("01resto","closing","read") && $user->hasRight("stock","lire")','target'=>'','user'=>0,
        );
    }

    public function init($options = '')
    {
        global $conf;
        if ($this->_load_tables('/01resto/sql/') <= 0) return -1;
        $this->db->begin();
        // Refresh only this module's menus; keep existing permission assignments and data.
        if ($this->delete_menus() > 0) {
            $this->db->rollback();
            return -1;
        }
        $result = $this->_init(array(), $options);
        if ($result > 0) {
            // Refresh contexts when upgrading an already enabled installation.
            if (dolibarr_set_const($this->db, $this->const_name.'_HOOKS', json_encode($this->module_parts['hooks']), 'chaine', 0, '', $conf->entity) <= 0) {
                $this->db->rollback();
                return -1;
            }
            // Align the module key with its directory so Dolibarr can load its hooks.
            dolibarr_del_const($this->db, 'MAIN_MODULE_ZEROONERESTO', $conf->entity);
        }
        if ($result > 0) $this->db->commit();
        else $this->db->rollback();
        return $result;
    }
}
