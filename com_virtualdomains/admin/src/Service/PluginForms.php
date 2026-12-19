<?php

namespace Janguo\Component\VirtualDomains\Administrator\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Plugin\PluginHelper;

final class PluginForms
{
    /**
     * List enabled Virtual Domains plugin element names.
     *
     * @return string[] Enabled plugin names.
     */
    public static function enabledNames(): array
    {
        $names = [];
        foreach (PluginHelper::getPlugin('virtualdomains') as $plugin) {
            if (!preg_match('/^[a-z][a-z0-9_]*$/D', $plugin->name)) {
                throw new \UnexpectedValueException('Invalid Virtual Domains plugin name.');
            }
            $names[] = $plugin->name;
        }

        return $names;
    }

    /**
     * Append enabled plugins' domain fieldsets to a form.
     *
     * @param Form $form Domain editing form.
     * @return void
     */
    public static function append(Form $form): void
    {
        foreach (self::enabledNames() as $name) {
            $path = JPATH_PLUGINS . '/virtualdomains/' . $name . '/forms/domain.xml';
            if (!is_file($path)) {
                continue;
            }

            $source = new \DOMDocument();
            if (!$source->load($path, LIBXML_NONET) || $source->documentElement->tagName !== 'form') {
                throw new \UnexpectedValueException('Invalid Virtual Domains plugin form: ' . $path);
            }
            $language = Factory::getApplication()->getLanguage();
            $language->load('plg_virtualdomains_' . $name, JPATH_ADMINISTRATOR)
                || $language->load('plg_virtualdomains_' . $name, JPATH_PLUGINS . '/virtualdomains/' . $name);

            $fieldsets = [];
            $fields = [];
            $tabs = [];
            $ungrouped = [];
            foreach ($source->documentElement->childNodes as $fieldset) {
                if (!$fieldset instanceof \DOMElement) {
                    continue;
                }
                $section = $fieldset->getAttribute('name');
                if ($fieldset->tagName !== 'fieldset' || !preg_match('/^[a-z][a-z0-9_]*$/D', $section) || isset($fieldsets[$section])) {
                    throw new \UnexpectedValueException('Invalid Virtual Domains plugin fieldset: ' . $path);
                }
                $fieldsets[$section] = true;
                $document = new \DOMDocument('1.0', 'UTF-8');
                $root = $document->appendChild($document->createElement('form'));
                $target = $root->appendChild($document->createElement('fieldset'));
                foreach ($fieldset->attributes as $attribute) {
                    $target->setAttribute($attribute->name, $attribute->value);
                }
                $target->setAttribute('name', 'vdplugin_' . strlen($name) . '_' . $name . '_' . $section);
                if ($fieldset->hasAttribute('columns')) {
                    $columns = preg_split('/\s+/', trim($fieldset->getAttribute('columns')));
                    foreach ($columns as $column) {
                        if (!preg_match('/\Acol(?:-(?:sm|md|lg|xl|xxl))?(?:-(?:[1-9]|1[0-2]|auto))?\z/', $column)) {
                            throw new \UnexpectedValueException('Invalid Virtual Domains plugin columns: ' . $path);
                        }
                    }
                    $target->setAttribute('columns', implode(' ', $columns));
                }
                if ($fieldset->hasAttribute('tab')) {
                    $tab = $fieldset->getAttribute('tab');
                    if (!preg_match('/^[a-z][a-z0-9_]*$/D', $tab)) {
                        throw new \UnexpectedValueException('Invalid Virtual Domains plugin tab: ' . $path);
                    }
                    if (isset($ungrouped[$tab])) {
                        throw new \UnexpectedValueException('Conflicting Virtual Domains plugin tab: ' . $path);
                    }
                    $tabs[$tab] = true;
                    $target->setAttribute('tab', 'vdplugin_' . strlen($name) . '_' . $name . '_' . $tab);
                } else {
                    if (isset($tabs[$section])) {
                        throw new \UnexpectedValueException('Conflicting Virtual Domains plugin tab: ' . $path);
                    }
                    $ungrouped[$section] = true;
                }
                foreach (['params', 'plugins', $name] as $group) {
                    $target = $target->appendChild($document->createElement('fields'));
                    $target->setAttribute('name', $group);
                }
                foreach ($fieldset->childNodes as $field) {
                    if (!$field instanceof \DOMElement) {
                        continue;
                    }
                    $fieldName = $field->getAttribute('name');
                    if ($field->tagName !== 'field' || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $fieldName) || isset($fields[$fieldName])) {
                        throw new \UnexpectedValueException('Invalid Virtual Domains plugin field: ' . $path);
                    }
                    $fields[$fieldName] = true;
                    $target->appendChild($document->importNode($field, true));
                }
                if (!$form->load($document->saveXML(), false)) {
                    throw new \RuntimeException('Could not load Virtual Domains plugin form: ' . $path);
                }
            }
        }
    }
}
