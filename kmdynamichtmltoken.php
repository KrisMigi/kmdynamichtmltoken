<?php
if (!defined('_PS_VERSION_')) exit;

class kmdynamichtmltoken extends Module
{
    const CONF_MAP       = 'KMDHT_MAP_JSON';
    const CONF_APPLY_ALL = 'KMDHT_APPLY_ALL';
    const CONF_DEBUG     = 'KMDHT_DEBUG';

    public function __construct()
    {
        $this->name    = 'kmdynamichtmltoken';
        $this->version = '1.5.1';
        $this->author  = 'KM';
        $this->tab     = 'front_office_features';
        $this->need_instance = 0;
        parent::__construct();

        $this->displayName = $this->l('KM Dynamic HTML Token');
        $this->description = $this->l('Podmienia tokeny [[TOKEN]] w treści HTML na aktualne ceny produktów/kombinacji.');
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];
    }

    public function install()
    {
        return parent::install()
            && $this->registerHook('filterOutput')
            && $this->registerHook('actionOutputHTMLBefore')
            && $this->registerHook('actionOutputHTMLAfter')
            && $this->registerHook('header')
            && $this->registerHook('displayHeader')
            && Configuration::updateValue(self::CONF_MAP, json_encode([]))
            && Configuration::updateValue(self::CONF_APPLY_ALL, 0)
            && Configuration::updateValue(self::CONF_DEBUG, 0);
    }

    public function uninstall()
    {
        Configuration::deleteByName(self::CONF_MAP);
        Configuration::deleteByName(self::CONF_APPLY_ALL);
        Configuration::deleteByName(self::CONF_DEBUG);
        return parent::uninstall();
    }

    public function getContent()
    {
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
            Configuration::updateValue(self::CONF_APPLY_ALL, $applyAll);
            Configuration::updateValue(self::CONF_DEBUG, $debug);
            Configuration::updateValue(self::CONF_MAP, json_encode($rows, JSON_UNESCAPED_UNICODE));
            $out .= $this->displayConfirmation($this->l('Ustawienia zapisane.'));
        }

        $this->context->smarty->assign([
            'apply_all'   => (bool) Configuration::get(self::CONF_APPLY_ALL),
            'debug_on'    => (bool) Configuration::get(self::CONF_DEBUG),
            'rows'        => $this->getMap(),
            'module_dir'  => $this->_path,
            'module_name' => $this->name,
        ]);
        return $out . $this->fetch('module:'.$this->name.'/views/templates/admin/configure.tpl');
    }

    /* ------------ WARSTWA 1: filterOutput (PS8/9) ------------ */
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

    /* ------------ WARSTWA 2: legacy before/after ------------ */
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

    /* ------------ WARSTWA 3: Smarty outputfilter ------------ */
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

    /* ------------ LOGIKA ------------ */
    private function shouldProcessCurrentPage()
    {
        if ((bool) Configuration::get(self::CONF_APPLY_ALL)) return true;
        $ctrl = $this->context->controller->php_self ?? '';
        return in_array($ctrl, ['index','cms'], true);
    }

    /**
     * Główna podmiana + opcjonalne owijki debug wokół cen.
     * $sourceHook przekazuje nazwę „ścieżki”, która wykonała podmianę (logi/markery).
     */
    private function replaceTokensInHtml($html, $sourceHook = 'n/a')
    {
        $map = $this->getMap();
        if (!$map || !is_string($html) || $html === '') return $html;

        $debug = $this->isDebug();
        $replaced = [];

        foreach ($map as $row) {
            $token = (string) ($row['token'] ?? '');
            $idp   = (int) ($row['id_product'] ?? 0);
            $ipa   = (int) ($row['id_product_attribute'] ?? 0);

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

    private function getMap()
    {
        $json = (string) Configuration::get(self::CONF_MAP);
        $data = $json ? json_decode($json, true) : [];
        return is_array($data) ? $data : [];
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

    /** PS8/9: currentLocale->formatPrice; PS1.7: Tools::displayPrice; fallback: prosty format */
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

    /* ------------ DEBUG / MARKERY ------------ */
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
}
