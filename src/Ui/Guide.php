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
    /**
     * Address to copy, then one tab per agent with its steps. Plain radio buttons drive the tabs
     * (no script needed); form="" keeps them out of any surrounding form.
     */
    public static function agents(Lang $lang, string $mcpUrl): string
    {
        $agents = ['chatgpt' => 'ChatGPT', 'claude' => 'Claude', 'other' => $lang->t('guide.other')];
        $bar = $panels = '';
        foreach (array_keys($agents) as $i => $key) {
            $id = 'es-agent-' . $key;
            $bar .= '<input class="es-tabs__input" type="radio" name="es-agent-tab" id="' . $id . '" form="es-none" value="' . $key . '"' . ($i === 0 ? ' checked' : '') . '>'
                . '<label class="es-tabs__tab" for="' . $id . '" data-tab="' . ($i + 1) . '">' . Html::e($agents[$key]) . '</label>';
            $panels .= '<ol class="es-tabs__panel es-agent__steps" data-tab="' . ($i + 1) . '" aria-label="' . Html::e($agents[$key]) . '">';
            foreach ($lang->list('guide.' . ($key === 'other' ? 'other_steps' : $key)) as $step) {
                $panels .= '<li>' . self::step($step) . '</li>';
            }
            $panels .= '</ol>';
        }

        return '<div class="es-guide" data-copy-failed="' . Html::e($lang->t('setup.copy_failed')) . '"><p class="es-field__label">' . Html::e($lang->t('guide.address')) . '</p>'
            . Html::copyable($mcpUrl, $lang->t('ui.copy'), $lang->t('ui.copied'))
            . '<fieldset class="es-tabs"><legend class="es-guide__pick">' . Html::e($lang->t('guide.pick')) . '</legend>'
            . '<div class="es-tabs__bar">' . $bar . '</div><div class="es-tabs__panels">' . $panels . '</div></fieldset></div>';
    }

    /**
     * One step, written "Short title — details": the title in bold on its own line, the details under it.
     * **words** become bold (buttons, menus) and `words` become code (values to type).
     */
    private static function step(string $text): string
    {
        $format = static fn (string $t): string => (string) preg_replace(['/\*\*(.+?)\*\*/u', '/`(.+?)`/u'], ['<strong>$1</strong>', '<code>$1</code>'], Html::e($t));
        $parts = explode(' — ', $text, 2);
        if (count($parts) === 1) {
            return '<span class="es-step-text">' . $format($text) . '</span>';
        }

        return '<span class="es-step-title">' . $format($parts[0]) . '</span><span class="es-step-text">' . $format($parts[1]) . '</span>';
    }

    /** Manual confirmations stay in this document. Copying an address proves no access. */
    public static function firstUse(Lang $lang, string $access): string
    {
        $e = Html::e(...);
        $items = '';
        foreach ($access === 'read' ? ['auth', 'read'] : ['auth', 'read', 'draft'] as $step) {
            $prompt = $step === 'auth' ? '' : '<blockquote>' . $e($lang->t('setup.prompt_' . $step)) . '</blockquote>';
            $items .= '<li>' . $prompt . '<label><input type="checkbox" autocomplete="off">'
                . $e($lang->t('setup.first_' . $step)) . '</label></li>';
        }

        return '<details class="es-first"><summary>' . Html::icon('check') . $e($lang->t('setup.first_title')) . '</summary>'
            . '<p>' . $e($lang->t('setup.first_hint')) . '</p><ul>' . $items . '</ul>'
            . '<p>' . $e($lang->t('setup.missing_client')) . '</p></details>';
    }

    /** New-mail alerts: an optional extra, folded in its own card; open, it gives three moves and the command. */
    public static function cron(Lang $lang, string $command, int $level = 2, bool $open = false): string
    {
        $steps = '';
        foreach ($lang->list('guide.cron_how') as $i => $step) {
            $steps .= '<li>' . Html::e($step) . ($i === 2 ? Html::copyable($command, $lang->t('ui.copy'), $lang->t('ui.copied')) : '') . '</li>';
        }

        return '<details class="es-details es-cron"' . ($open ? ' open' : '') . '>'
            . '<summary class="es-cron__head"><span class="es-cron__icon" aria-hidden="true">' . Html::icon('bell') . '</span>'
            . '<span class="es-cron__words"><span class="es-cron__title-line"><span class="es-section__title" role="heading" aria-level="' . $level . '">' . Html::e($lang->t('guide.cron_title')) . '</span>'
            . '<span class="es-cron__badge">' . Html::e($lang->t('guide.optional')) . '</span></span>'
            . '<span class="es-cron__lead">' . Html::e($lang->t('guide.cron_text')) . '</span></span></summary>'
            . '<div class="es-cron__body"><ol class="es-cron__steps">' . $steps . '</ol>'
            . '<p class="es-field__hint es-cron__note">' . Html::e($lang->t('guide.cron_note')) . '</p></div></details>';
    }
}
