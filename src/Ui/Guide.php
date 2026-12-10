<?php

declare(strict_types=1);

namespace Estafette\Ui;

/**
 * Explanations shown after the installation and in the settings: how to
 * connect each agent, and the optional new email alerts.
 */
final class Guide
{
    /** The MCP address with a copy button, then the steps for each agent. */
    public static function agents(Lang $lang, string $mcpUrl): string
    {
        $html = '<div class="es-guide"><p class="es-field__label">' . Html::e($lang->t('guide.address')) . '</p>'
            . Html::copyable($mcpUrl, $lang->t('ui.copy'), $lang->t('ui.copied'))
            . '<p class="es-guide__pick">' . Html::e($lang->t('guide.pick')) . '</p><div class="es-agents">';
        foreach (['chatgpt' => 'ChatGPT', 'claude' => 'Claude', 'other' => $lang->t('guide.other')] as $key => $label) {
            $html .= '<details class="es-agent" name="es-agent"' . ($key === 'chatgpt' ? ' open' : '') . '><summary class="es-agent__name">' . Html::e($label) . '</summary><ol class="es-agent__steps">';
            foreach ($lang->list('guide.' . ($key === 'other' ? 'other_steps' : $key)) as $step) {
                $html .= '<li>' . Html::e($step) . '</li>';
            }
            $html .= '</ol></details>';
        }

        return $html . '</div></div>';
    }

    public static function cron(Lang $lang, string $command, int $level = 2): string
    {
        return '<section class="es-section es-cron" aria-labelledby="es-cron-title"><h' . $level . ' class="es-section__title" id="es-cron-title">' . Html::e($lang->t('guide.cron_title')) . '</h' . $level . '>'
            . '<p>' . Html::e($lang->t('guide.cron_text')) . '</p>' . Html::copyable($command, $lang->t('ui.copy'), $lang->t('ui.copied'))
            . '<p class="es-field__hint">' . Html::e($lang->t('guide.cron_steps')) . '</p><p class="es-field__hint">' . Html::e($lang->t('guide.cron_note')) . '</p></section>';
    }
}
