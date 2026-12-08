<?php

/**
 * @package     Webmarka.Redkollegiya
 * @subpackage  plg_editors-xtd_wmarka_redkollegiya
 * @copyright   (C) 2026 Beibit Sakhanov
 * @license     GNU General Public License version 3 or later; see LICENSE
 */

namespace Webmarka\Plugin\EditorsXtd\Redkollegiya\Extension;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Editor\Button\Button;
use Joomla\CMS\Event\Editor\EditorButtonsSetupEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\SubscriberInterface;

\defined('_JEXEC') or die;

/**
 * Кнопки «Проверить текст» (типограф, затем вычитка), «Типограф» и «Вычитка» в редакторе. Типограф расставляет «ёлочки», тире,
 * минус, неразрывные пробелы, десятичную запятую и «ё»; вычитка показывает находки (следы чат-ботов, канцелярит, ошибки по закрытым спискам Розенталя), а вносит
 * только принятые. Настройки — у компонента Webmarka Редколлегия. В TinyMCE — пункты меню «Контент» и (по настройке) кнопки на панели.
 * Только в панели управления: текст прогоняет страница компонента в админке, а сеанс сайта с сеансом админки не общий.
 */
final class Redkollegiya extends CMSPlugin implements SubscriberInterface
{
    /** Кавычки-«ёлочки»: правка набора, а не орфографии. */
    private const ICON = '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true">'
        . '<path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"'
        . ' d="M7.5 7 3.5 12l4 5M11.5 7l-4 5 4 5M12.5 7l4 5-4 5M16.5 7l4 5-4 5"/></svg>';

    /** Лупа со строкой: вычитка — находки, а не правки. */
    private const ICON_PROOF = '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true">'
        . '<path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"'
        . ' d="M3.5 6.5h9M3.5 10.5h5M3.5 14.5h4M15 17.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM17.6 16.6l3 3"/></svg>';

    /** Лупа со строкой и галочкой: «Проверить текст» — типограф и вычитка вместе. */
    private const ICON_CHECK = '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true">'
        . '<path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"'
        . ' d="M3.5 6.5h12M3.5 10.5h7M3.5 14.5h5M11.5 17.5l3 3 6-7"/></svg>';

    public static function getSubscribedEvents(): array
    {
        return ['onEditorButtonsSetup' => 'onEditorButtonsSetup'];
    }

    public function onEditorButtonsSetup(EditorButtonsSetupEvent $event): void
    {
        $app  = $this->getApplication();
        $user = $app->getIdentity();

        if (\in_array($this->_name, $event->getDisabledButtons(), true) || !$app->isClient('administrator')
            || !ComponentHelper::isEnabled('com_wmarka_redkollegiya') || !$user || !$user->id) {
            return;
        }

        $this->loadLanguage();
        $doc   = $app->getDocument();
        $wa    = $doc->getWebAssetManager();
        $text  = Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_BUTTON');
        $proof = Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_PROOF');
        $check = Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_CHECK');
        $own   = (int) $this->params->get('check', 1);
        $apart = (int) $this->params->get('separate', 1);
        $base  = Uri::base(true) . '/index.php?option=com_wmarka_redkollegiya&format=json&task=';

        // и для меню «Контент», и для кнопок на панели: действия должны быть зарегистрированы, даже если разметка кнопок не выводится.
        // Сценарии типографа и вычитки отдают свои функции сценарию «Проверить текст» через карту импорта, а не отдельным тегом
        $importmap = ['importmap' => true];

        foreach ([
            $this->_name             => ['button.js', ['editors'], $importmap],
            $this->_name . '_proof'  => ['proof.js', ['editors', 'joomla.dialog'], $importmap],
            $this->_name . '_check'  => ['check.js', ['editors', 'editor-button.' . $this->_name, 'editor-button.' . $this->_name . '_proof'], []],
        ] as $name => [$file, $deps, $options]) {
            if (!$wa->assetExists('script', 'editor-button.' . $name)) {
                $wa->registerScript('editor-button.' . $name, 'com_wmarka_redkollegiya/' . $file, $options, ['type' => 'module'], $deps);
            }

            $wa->useScript('editor-button.' . $name);
        }

        $wa->getRegistry()->addExtensionRegistryFile('com_wmarka_redkollegiya');
        $wa->useStyle('com_wmarka_redkollegiya.proof');

        $doc->addScriptOptions('com_wmarka_redkollegiya.button', [
            'url'     => $base . 'typograph.process',
            'error'   => Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_ERROR'),
            'changed' => Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_CHANGED'),
        ]);
        $doc->addScriptOptions('com_wmarka_redkollegiya.proof', [
            'check' => $base . 'proof.check',
            'apply' => $base . 'proof.apply',
            'text'  => array_map(static fn ($k) => Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_PROOF_' . strtoupper($k)), array_combine(
                ['title', 'lead', 'accept', 'decline', 'seen', 'remove', 'acceptAuto', 'acceptGroup', 'apply', 'close', 'error', 'changed', 'checking'],
                ['title', 'lead', 'accept', 'decline', 'seen', 'remove', 'accept_auto', 'accept_group', 'apply', 'close', 'error', 'changed', 'checking']
            )),
        ]);

        $toolbar  = (int) $this->params->get('toolbar', 1);
        $blocks   = (string) $this->params->get('blocks', 'news') === 'news';
        $headings = (int) $this->params->get('headings', 1);
        $lists    = (int) $this->params->get('lists_more', 1);

        if ($event->getEditorType() === 'tinymce' && ($toolbar || $blocks || $headings || $lists)) {
            $wa->useScript('com_wmarka_redkollegiya.tinymce');
            $doc->addScriptOptions('com_wmarka_redkollegiya.tinymce', [
                'place'   => (string) $this->params->get('place', 'start'),
                // список «Блоки» без H1 (он один на странице — заголовок материала), H5, H6 и «Предварительно форматированного»
                'blockFormats' => $blocks ? implode('; ', [
                    Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_BLOCK_P') . '=p',
                    Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_BLOCK_H2') . '=h2',
                    Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_BLOCK_H3') . '=h3',
                    Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_BLOCK_H4') . '=h4',
                ]) : '',
                // подзаголовки кнопками на месте выпадающего списка «Формат» / «Блоки»: H2, H3, H4 видны сразу
                'headings' => $headings ? array_map(static fn ($h) => ['tag' => $h, 'text' => strtoupper($h),
                    'tooltip' => Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_BLOCK_' . strtoupper($h))], ['h2', 'h3', 'h4']) : [],
                // списки — под «⋯», а на их место — кнопки вставки: «Изображение», «Мультимедиа» или Фототека, Видео и Файлотека Wmarka Media
                'listsMore' => (bool) $lists,
                'buttons' => !$toolbar ? [] : array_merge(
                    $own ? [['name' => 'wmarkacheck', 'action' => 'wmarka-check', 'text' => $check, 'icon' => self::ICON_CHECK,
                        'tooltip' => Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_CHECK_TOOLTIP')]] : [],
                    $apart ? [
                        ['name' => 'wmarkatypograph', 'action' => 'wmarka-typograph', 'text' => $text, 'icon' => self::ICON,
                            'tooltip' => Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_TOOLTIP')],
                        ['name' => 'wmarkaproof', 'action' => 'wmarka-proof', 'text' => $proof, 'icon' => self::ICON_PROOF,
                            'tooltip' => Text::_('PLG_EDITORS-XTD_WMARKA_REDKOLLEGIYA_PROOF_TOOLTIP')],
                    ] : []
                ),
            ]);
        }

        // меню «Контент»: «Проверить текст» первой
        $menu = array_filter([
            $own   ? [$this->_name . '_check', 'wmarka-check', $check, 'checkbox', self::ICON_CHECK] : null,
            $apart ? [$this->_name, 'wmarka-typograph', $text, 'spell-check', self::ICON] : null,
            $apart ? [$this->_name . '_proof', 'wmarka-proof', $proof, 'search', self::ICON_PROOF] : null,
        ]);

        foreach ($menu as [$name, $action, $label, $icon, $svg]) {
            $event->getButtonsRegistry()->add(new Button($name, [
                'action'  => $action,
                'text'    => $label,
                'icon'    => $icon,
                'iconSVG' => $svg,
                'name'    => $this->_type . '_' . $name,
            ]));
        }
    }
}
