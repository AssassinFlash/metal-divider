<?php
// Keep Live Helper Chat's timer, message ID and visibility rules in its native template.
if (!empty($visitorRender) && in_array(trim($metaMessage['text'] ?? ''), array('', 'Typing', 'Typing...', 'Typing…'), true)) {
    $mdvTypingLang = erLhcoreClassExtensionMdvisitor::chatLanguage($chat ?? null);
    if ($mdvTypingLang !== 'en') {
        $metaMessage['text'] = erLhcoreClassExtensionMdvisitor::TYPING_LABELS[$mdvTypingLang];
    }
}
include erLhcoreClassSystem::instance()->SiteDir . 'design/defaulttheme/tpl/lhgenericbot/message/content/typing.tpl.php';
?>
