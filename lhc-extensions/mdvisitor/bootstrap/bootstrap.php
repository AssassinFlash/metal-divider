<?php

/**
 * Live Helper Chat loads this when the extension name mdvisitor is enabled.
 * The class name is erLhcoreClassExtension plus ucfirst(mdvisitor).
 */
class erLhcoreClassExtensionMdvisitor
{
    public const TYPING_LABELS = array(
        'en' => 'Typing',
        'zh' => '正在输入…',
        'es' => 'Escribiendo…',
        'pt-br' => 'Digitando…',
        'de' => 'Schreibt…',
        'fr' => 'En train d’écrire…',
        'ar' => 'جارٍ الكتابة…',
        'id' => 'Sedang mengetik…',
        'vi' => 'Đang nhập…',
    );

    public static function chatLanguage($chat): string
    {
        $normalize = static function (string $raw): string {
            $clean = strtolower(trim($raw));
            if ($clean === '') {
                return '';
            }
            if (strpos($clean, 'zh') === 0) {
                return 'zh';
            }
            if (strpos($clean, 'pt') === 0) {
                return 'pt-br';
            }
            return isset(self::TYPING_LABELS[$clean]) ? $clean : '';
        };
        if (isset($_GET['mdvlang']) && is_string($_GET['mdvlang'])) {
            $fromGet = $normalize($_GET['mdvlang']);
            if ($fromGet !== '') {
                return $fromGet;
            }
        }
        if (isset($chat->chat_locale) && is_string($chat->chat_locale)) {
            $fromChat = $normalize($chat->chat_locale);
            if ($fromChat !== '') {
                return $fromChat;
            }
        }
        $urlCandidates = array();
        if (isset($chat->referrer) && is_string($chat->referrer) && $chat->referrer !== '') {
            $urlCandidates[] = $chat->referrer;
        }
        if (isset($_SERVER['HTTP_REFERER']) && is_string($_SERVER['HTTP_REFERER']) && $_SERVER['HTTP_REFERER'] !== '') {
            $httpRef = $_SERVER['HTTP_REFERER'];
            $refQuery = (string) parse_url($httpRef, PHP_URL_QUERY);
            if ($refQuery !== '') {
                parse_str($refQuery, $refParams);
                if (!empty($refParams['mdvlang']) && is_string($refParams['mdvlang'])) {
                    $fromRefLang = $normalize($refParams['mdvlang']);
                    if ($fromRefLang !== '') {
                        return $fromRefLang;
                    }
                }
                if (!empty($refParams['URLReferer']) && is_string($refParams['URLReferer'])) {
                    $urlCandidates[] = $refParams['URLReferer'];
                }
            }
            $urlCandidates[] = $httpRef;
        }
        foreach ($urlCandidates as $candidate) {
            $candNorm = strpos($candidate, '//') === 0 ? 'https:' . $candidate : $candidate;
            $path = (string) parse_url($candNorm, PHP_URL_PATH);
            if ($path !== '' && preg_match('#/(zh|es|pt-br|de|fr|ar|id|vi)(?:/|$)#i', $path, $m)) {
                return strtolower($m[1]);
            }
        }
        return 'en';
    }

    public function run()
    {
        // Templates and assets are resolved by erLhcoreClassDesign from
        // extension/mdvisitor/design/mdvisitortheme/.
        // Hostinger shared MySQL defaults wait_timeout to 20s; raise the
        // session timeout so LHC's open transaction survives synchronous AI
        // webhook turns.
        try {
            $db = ezcDbInstance::get();
            $db->query('SET SESSION wait_timeout = 120, SESSION interactive_timeout = 120');
        } catch (Throwable $e) {
            // Ignore when database is not yet initialized.
        }
    }
}
