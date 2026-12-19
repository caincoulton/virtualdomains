<?php

namespace Joomla\Plugin\Virtualdomains\Custom\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\EventInterface;
use Joomla\Event\SubscriberInterface;

final class Custom extends CMSPlugin implements SubscriberInterface
{
    /**
     * Declare the domain editing events handled by this plugin.
     *
     * @return array<string, string> Event-to-method mapping.
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepareData' => 'prepareData',
            'onContentBeforeSave' => 'beforeSave',
        ];
    }

    /**
     * Convert stored custom values to repeatable form rows.
     *
     * @param EventInterface $event Joomla data preparation event.
     * @return void
     */
    public function prepareData(EventInterface $event): void
    {
        if ($event->getArgument('context', $event->getArgument(0)) !== 'com_virtualdomains.virtualdomain') {
            return;
        }
        $data = $event->getArgument('data', $event->getArgument(1));
        if (!is_object($data)) {
            return;
        }
        $params = $data->params ?? [];
        if (is_string($params)) {
            $params = json_decode($params, true, 512, JSON_THROW_ON_ERROR);
        }
        if (!is_array($params)) {
            throw new \UnexpectedValueException('Invalid Virtual Domain parameters.');
        }
        $custom = $params['plugins']['custom'] ?? [];
        if (!is_array($custom)) {
            throw new \UnexpectedValueException('Invalid custom configuration.');
        }
        $rows = [];
        foreach ($custom as $key => $value) {
            $rows[] = ['key' => (string) $key, 'value' => $value];
        }
        $params['plugins']['custom'] = ['present' => 1, 'rows' => $rows];
        $data->params = $params;
        if (method_exists($event, 'updateData')) {
            $event->updateData($data);
        } else {
            $event->setArgument(1, $data);
        }
    }

    /**
     * Convert validated form rows to the stored custom value map.
     *
     * @param EventInterface $event Joomla before-save event.
     * @return void
     */
    public function beforeSave(EventInterface $event): void
    {
        if ($event->getArgument('context', $event->getArgument(0)) !== 'com_virtualdomains.virtualdomain') {
            return;
        }
        $data = $event->getArgument('data', $event->getArgument(3));
        $custom = $data['params']['plugins']['custom'] ?? null;
        if (!is_array($custom) || !isset($custom['present']) || !is_array($custom['rows'] ?? null)) {
            return;
        }
        $rows = $custom['rows'];
        $values = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['key']) || !is_string($row['key']) || $row['key'] === ''
                || !array_key_exists('value', $row) || !is_string($row['value']) || array_key_exists($row['key'], $values)) {
                throw new \UnexpectedValueException('Invalid or duplicate custom configuration key.');
            }
            $values[$row['key']] = $row['value'];
        }
        $table = $event->getArgument('subject', $event->getArgument(1));
        $params = json_decode($table->params, true, 512, JSON_THROW_ON_ERROR);
        $params['plugins']['custom'] = (object) $values;
        $table->params = json_encode($params, JSON_THROW_ON_ERROR);
    }
}
