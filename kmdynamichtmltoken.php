<?php
if (!defined('_PS_VERSION_')) exit;

class kmdynamichtmltoken extends Module
{
    /* ====== CONFIG KEYS ====== */
    const CONF_MAP       = 'KMDHT_MAP_JSON';   // lustrzana kopia w JSON (back-compat)
    const CONF_APPLY_ALL = 'KMDHT_APPLY_ALL';
    const CONF_DEBUG     = 'KMDHT_DEBUG';

    /* ====== DB TABLE ====== */
    const TABLE_MAP = 'kmdht_map'; // pełna: _DB_PREFIX_.'kmdht_map'

    public function __construct()
    {
        $this->name    = 'kmdynamichtmltoken';
        $this->version = '1.6.0';
        $this->author  = 'KM';
        $this->tab     = 'front_office_features';
        $this->need_instance = 0;

        parent::__construct();

        $this->displayName = $this->l('KM Dynamic HTML Token');
        $this->description = $this->l('Podmienia tokeny [[TOKEN]] w treści HTML na aktualne ceny produktów/kombinacji.');
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];
    }

    /* ==================== INSTALL / UNINSTALL ==================== */

    public function install()
    {
        return parent::install()
            && $this->registerHook('filterOutput')
            && $this->registerHook('actionOutputHTMLBefore')
            && $this->registerHook('actionOutputHTMLAfter')
            && $this->registerHook('header')
            && $this->registerHook('displayHeader')
            && Configuration::updateValue(self::CONF_APPLY_ALL, 0)
            && Configuration::updateValue(self::CONF_DEBUG, 0)
            && $this->installDb()
            && $this->migrateLegacyConfToDb(); // przenieś stare JSON -> tabela
    }

    public function uninstall()
    {
        Configuration::deleteByName(self::CONF_MAP);
        Configuration::deleteByName(self::CONF_APPLY_ALL);
        Configuration::deleteByName(self::CONF_DEBUG);

        // Jeśli chcesz usuwać tabelę przy odinstalowaniu — odkomentuj:
        // $this->dropDb();

        return parent::uninstall();
    }

    private function tableName()
    {
        return _DB_PREFIX_ . self::TABLE_MAP;
    }

    private function installDb()
    {
        $sql = sprintf(
            'CREATE TABLE IF NOT EXISTS `%s` (
                `id_kmdht_map` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `token` VARCHAR(128) NOT NULL,
                `id_product` INT UNSIGNED NOT NULL,
                `id_product_attribute` INT UNSIGNED NULL DEFAULT NULL,
                `date_add` DATETIME NOT NULL,
                `date_upd` DATETIME NOT NULL,
                PRIMARY KEY (`id_kmdht_map`),
                UNIQUE KEY `uniq_token_prod_attr` (`token`, `id_product`, `id_product_attribute`),
                KEY `idx_token` (`token`),
                KEY `idx_product` (`id_product`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;',
            pSQL($this->tableName())
        );

        return Db::getInstance()->execute($sql);
    }

    private function dropDb()
    {
        $sql = 'DROP TABLE IF EXISTS `' . pSQL($this->tableName()) . '`';
        return Db::getInstance()->execute($sql);
    }

    private function tableExists()
    {
        $sql = 'SHOW TABLES LIKE "' . pSQL($this->tableName()) . '"';
        $res = Db::getInstance()->executeS($sql);
        return !empty($res);
    }

    private function migrateLegacyConfToDb()
    {
        // Jeśli tabela nie istnieje, tworzymy
        if (!$this->tableExists()) {
            if (!$this->installDb()) {
                return false;
            }
        }

        // Jeśli w tabeli już coś jest — nic nie migrujemy
        $exists = Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . pSQL($this->tableName()) . '`');
        if ((int)$exists > 0) {
            return true;
        }

        // Pobierz stare JSON
        $json = (string) Configuration::get(self::CONF_MAP);
        if (!$json) return true;

        $rows = json_decode($json, true);
        if (!is_array($rows) || empty($rows)) return true;

        return $this->saveMapToDb($rows, $mirrorJson = false);
    }

    /* ==================== BACK-OFFICE ==================== */

    public function getContent()
    {
        // Na wszelki wypadek db schema
        if (!$this->tableExists()) {
            $this->installDb();
        }

        $out = '';
        if (Tools::isSubmit('submitKMDynamicTokenSave') || Tools::isSubmit('submitKMDHT')) {
            $applyAll = (int) Tools::getValue('kmdht_apply_all', 0);
            $debug    = (int) Tools::getValue('kmdht_debug', 0);

            $tokens = (array) Tools::getValue('kmdht_token', []);
            $ids    = (array) Tools::getValue('kmdht_id_product', []);
            $ipas   = (array) Tools::getValue('kmdht_id_product_attribute', []);

            $rows = [];
            $cnt  = max(count($tokens), count($ids), count($ipas));
            for ($i = 0; $i < $cnt; $i++) {
                $token = isset($tokens[$i]) ? $this->normalizeToken($tokens[$i]) : '';
                $idp   = isset($ids[$i])    ? (int) $ids[$i] : 0;
                $ipa   = isset($ipas[$i])   ? (int) $ipas[$i] : 0;

                if ($token !== '' && $idp > 0) {
                    $rows[] = [
                        'token'                => $token,
                        'id_product'           => $idp,
                        'id_product_attribute' => ($ipa > 0 ? $ipa : null),
                    ];
                }
            }

            // zapis konfiguracji prostych flag
            Configuration::updateValue(self::CONF_APPLY_ALL, $applyAll);
            Configuration::updateValue(self::CONF_DEBUG, $debug);

            // zapis mapy do tabeli + lustrzany JSON (dla kompatybilności)
            if ($this->saveMapToDb($rows, $mirrorJson = true)) {
                $out .= $this->displayConfirmation($this->l('Ustawienia zapisane.'));
            } else {
                $out .= $this->displayError($this->l('Błąd zapisu do bazy.'));
            }
        }

        $this->context->smarty->assign([
            'apply_all'   => (bool) Configuration::get(self::CONF_APPLY_ALL),
            'debug_on'    => (bool) Configuration::get(self::CONF_DEBUG),
            'rows'        => $this->getMap(), // teraz czyta z tabeli (fallback: JSON)
            'module_dir'  => $this->_path,
            'module_name' => $this->name,
        ]);

        return $out . $this->fetch('module:'.$this->name.'/views/templates/admin/configure.tpl');
    }

    /* ==================== WARSTWA 1: filterOutput (PS8/9) ==================== */

    public function hookFilterOutput($params)
    {
        $html = null; $response = null;

        if (isset($params['html']) && is_string($params['html'])) {
            $html = $params['html'];
        } elseif (isset($params['content']) && is_string($params['content'])) {
            $html = $params['content'];
        } elseif (isset($params['response']) && is_object($params['response']) && method_exists($params['response'], 'getContent')) {
            $response = $params['response'];
            $html = (string) $response->getContent();
        }

        if (!is_string($html) || $html === '') {
            return isset($params['html']) ? ($params['html'] ?? '') : (isset($params['content']) ? ($params['content'] ?? '') : '');
        }

        $markInfo = $this->buildMarkInfo('filterOutput');
        $this->addLog('enter filterOutput');

        if (!$this->shouldProcessCurrentPage()) {
            $new = $this->injectMarker($html, $markInfo.' [SKIP by shouldProcess]');
            if ($response) { $response->setContent($new); }
            return $new;
        }

        $new = $this->replaceTokensInHtml($html, 'filterOutput');
        $new = $this->injectMarker($new, $markInfo);

        if ($response) {
            $response->setContent($new);
        }
        return $new;
    }

    /* ==================== WARSTWA 2: legacy before/after ==================== */

    public function hookActionOutputHTMLBefore($params)
    {
        if (isset($params['html']) && is_string($params['html']) && $params['html'] !== '') {
            $this->addLog('enter actionOutputHTMLBefore');
            if ($this->shouldProcessCurrentPage()) {
                $params['html'] = $this->replaceTokensInHtml($params['html'], 'actionOutputHTMLBefore');
            }
            $params['html'] = $this->injectMarker($params['html'], $this->buildMarkInfo('actionOutputHTMLBefore'));
            return $params['html'];
        }
    }

    public function hookActionOutputHTMLAfter($params)
    {
        if (isset($params['html']) && is_string($params['html']) && $params['html'] !== '') {
            $this->addLog('enter actionOutputHTMLAfter');
            if ($this->shouldProcessCurrentPage()) {
                $params['html'] = $this->replaceTokensInHtml($params['html'], 'actionOutputHTMLAfter');
            }
            $params['html'] = $this->injectMarker($params['html'], $this->buildMarkInfo('actionOutputHTMLAfter'));
            return $params['html'];
        }
    }

    /* ==================== WARSTWA 3: Smarty outputfilter ==================== */

    public function hookHeader()
    {
        if (!isset($this->context->smarty)) return;
        static $registered = false;
        if (!$registered) {
            $this->context->smarty->registerFilter('output', [$this, 'smartyOutputFilter']);
            $registered = true;
        }
    }

    public function hookDisplayHeader($params)
    {
        $this->hookHeader(); // upewnij się, że filtr jest zarejestrowany
        if ($this->isDebug()) {
            return '<style>.kmdht-debug{outline:1px dashed #e55353;padding:0 2px;}</style>';
        }
    }

    public function smartyOutputFilter($tpl_output, $template)
    {
        if (!is_string($tpl_output) || $tpl_output === '') return $tpl_output;

        $this->addLog('enter smartyOutputFilter');
        $markInfo = $this->buildMarkInfo('smartyOutputFilter');

        if (!$this->shouldProcessCurrentPage()) {
            return $this->injectMarker($tpl_output, $markInfo.' [SKIP by shouldProcess]');
        }

        $new = $this->replaceTokensInHtml($tpl_output, 'smartyOutputFilter');
        $new = $this->injectMarker($new, $markInfo);
        return $new;
    }

    /* ==================== LOGIKA ==================== */

    private function shouldProcessCurrentPage()
    {
        if ((bool) Configuration::get(self::CONF_APPLY_ALL)) return true;
        $ctrl = $this->context->controller->php_self ?? '';
        return in_array($ctrl, ['index','cms'], true);
    }

    private function replaceTokensInHtml($html, $sourceHook = 'n/a')
    {
        $map = $this->getMap();
        if (!$map || !is_string($html) || $html === '') return $html;

        $debug = $this->isDebug();
        $replaced = [];

        foreach ($map as $row) {
            $token = (string) ($row['token'] ?? '');
            $idp   = (int) ($row['id_product'] ?? 0);
            $ipa   = isset($row['id_product_attribute']) && $row['id_product_attribute'] !== null ? (int)$row['id_product_attribute'] : 0;

            if ($token === '' || $idp <= 0) continue;
            if (strpos($html, $token) === false) continue;

            $priceText = $this->getFormattedPrice($idp, $ipa);
            if ($priceText === null) continue;

            $out = $priceText;
            if ($debug) {
                $attrs = ' class="kmdht-debug"'
                    .' data-token="'.htmlspecialchars($token, ENT_QUOTES, 'UTF-8').'"'
                    .' data-id_product="'.$idp.'"'
                    .' data-id_attr="'.$ipa.'"';
                $out = '<span'.$attrs.'>'.$priceText.'</span>';
            }

            $count = 0;
            $html = str_replace($token, $out, $html, $count);
            if ($count > 0) {
                $replaced[] = $token;
            }
        }

        if (!empty($replaced)) {
            $this->addLog('replaced via '.$sourceHook.': '.implode(', ', $replaced));
        } else {
            $this->addLog('no tokens found on page via '.$sourceHook);
        }

        return $html;
    }

    private function getFormattedPrice($idProduct, $idProductAttribute = 0)
    {
        try {
            $context = $this->context ?: Context::getContext();
            $idAttr  = ($idProductAttribute > 0) ? (int) $idProductAttribute : 0;

            $specificPriceOutput = null;
            $price = Product::getPriceStatic(
                (int) $idProduct,
                true,  // z podatkiem
                $idAttr,
                6,
                null,
                false,
                true,
                1,
                false,
                null, null, null,
                $specificPriceOutput,
                true,
                true,
                $context
            );

            if ($price === false || $price === null) {
                return null;
            }

            return $this->formatPriceCompat($price, $context->currency);
        } catch (\Throwable $e) {
            $this->addLog('Price resolve failed: '.$e->getMessage(), 3);
            return null;
        }
    }

    private function formatPriceCompat($amount, $currency)
    {
        $context = $this->context ?: Context::getContext();

        // PS 8/9
        if (isset($context->currentLocale) && method_exists($context->currentLocale, 'formatPrice')) {
            return $context->currentLocale->formatPrice((float) $amount, $currency->iso_code);
        }

        // PS 1.7
        if (method_exists('Tools', 'displayPrice')) {
            return Tools::displayPrice((float) $amount, $currency);
        }

        // Awaryjnie
        $symbol = property_exists($currency, 'sign') ? $currency->sign : (property_exists($currency, 'iso_code') ? $currency->iso_code : '');
        return number_format((float) $amount, 2, ',', ' ') . ($symbol ? ' ' . $symbol : '');
    }

    /* ==================== STORAGE: DB + fallback JSON ==================== */

    private function getMap()
    {
        // Preferuj tabelę
        if ($this->tableExists()) {
            $sql = 'SELECT `token`, `id_product`, `id_product_attribute`
                    FROM `' . pSQL($this->tableName()) . '`
                    ORDER BY `id_kmdht_map` ASC';
            $rows = Db::getInstance()->executeS($sql);
            if (is_array($rows)) {
                // znormalizuj null/ints
                foreach ($rows as &$r) {
                    $r['id_product'] = (int) $r['id_product'];
                    if ($r['id_product_attribute'] === null) {
                        // zostaw null
                    } else {
                        $r['id_product_attribute'] = (int) $r['id_product_attribute'];
                    }
                }
                return $rows;
            }
        }

        // Fallback: Configuration JSON (stara ścieżka)
        $json = (string) Configuration::get(self::CONF_MAP);
        $data = $json ? json_decode($json, true) : [];
        return is_array($data) ? $data : [];
    }

    private function saveMapToDb(array $rows, $mirrorJson = true)
    {
        if (!$this->tableExists()) {
            if (!$this->installDb()) return false;
        }

        $db = Db::getInstance();
        try {
            $db->execute('START TRANSACTION');

            // Czyścimy tabelę (bez TRUNCATE — różne uprawnienia)
            $db->execute('DELETE FROM `' . pSQL($this->tableName()) . '`');

            $now = date('Y-m-d H:i:s');

            foreach ($rows as $r) {
                $token = isset($r['token']) ? $this->normalizeToken($r['token']) : '';
                $idp   = isset($r['id_product']) ? (int)$r['id_product'] : 0;
                $ipa   = (isset($r['id_product_attribute']) && (int)$r['id_product_attribute'] > 0)
                        ? (int)$r['id_product_attribute'] : null;

                if ($token === '' || $idp <= 0) {
                    continue;
                }

                $sql = 'INSERT INTO `' . pSQL($this->tableName()) . '` 
                        (`token`, `id_product`, `id_product_attribute`, `date_add`, `date_upd`)
                        VALUES (
                            "' . pSQL($token) . '",
                            ' . (int)$idp . ',
                            ' . ($ipa !== null ? (int)$ipa : 'NULL') . ',
                            "' . pSQL($now) . '",
                            "' . pSQL($now) . '"
                        )';

                if (!$db->execute($sql)) {
                    throw new \Exception('Insert failed for token: '.$token);
                }
            }

            $db->execute('COMMIT');

            // lustrzana kopia JSON (opcjonalnie dla kompatybilności logiki gdzieś indziej)
            if ($mirrorJson) {
                Configuration::updateValue(self::CONF_MAP, json_encode($rows, JSON_UNESCAPED_UNICODE));
            }

            return true;
        } catch (\Throwable $e) {
            $db->execute('ROLLBACK');
            $this->addLog('saveMapToDb error: '.$e->getMessage(), 3);
            return false;
        }
    }

    /* ==================== UTILS ==================== */

    private function isDebug()
    {
        return (bool) Configuration::get(self::CONF_DEBUG);
    }

    private function buildMarkInfo($hookName)
    {
        $ctrl = $this->context->controller->php_self ?? '';
        $host = Tools::getHttpHost(true);
        $uri  = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
        $cnt  = count($this->getMap());
        return "KMDHT DEBUG: hook={$hookName}; ctrl={$ctrl}; map={$cnt}; uri={$host}{$uri}; ts=".date('c');
    }

    private function injectMarker($html, $text)
    {
        if (!$this->isDebug()) return $html;

        $comment = "\n<!-- {$text} -->\n";
        if (false !== ($pos = stripos($html, '</body>'))) {
            return substr($html, 0, $pos) . $comment . substr($html, $pos);
        }
        if (false !== ($pos = stripos($html, '</html>'))) {
            return substr($html, 0, $pos) . $comment . substr($html, $pos);
        }
        return $html . $comment;
    }

    private function addLog($msg, $severity = 1)
    {
        if (class_exists('PrestaShopLogger')) {
            PrestaShopLogger::addLog('[kmdynamichtmltoken] ' . $msg, (int) $severity, null, 'Module', (int) $this->id);
        }
    }

    private function normalizeToken($token)
    {
        $t = trim(strip_tags((string)$token));
        if ($t === '') return '';
        if (!preg_match('/^\[\[[^\[\]\r\n\t ]+\]\]$/u', $t)) {
            $t = preg_replace('/\s+/', '', $t);
            if (!preg_match('/^\[\[.*\]\]$/u', $t)) $t = '[['.$t.']]';
        }
        return $t;
    }
}
