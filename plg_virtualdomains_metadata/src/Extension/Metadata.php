<?php

namespace Joomla\Plugin\Virtualdomains\Metadata\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use VirtualDomains\Service\VirtualDomainsService;

final class Metadata extends CMSPlugin implements SubscriberInterface
{
    /**
     * @return array<string, string> Runtime event mapping.
     */
    public static function getSubscribedEvents(): array
    {
        return ['onVirtualDomainReady' => 'applyConfiguration'];
    }

    /**
     * Apply configured default metadata for the active domain.
     *
     * @return void
     */
    public function applyConfiguration(): void
    {
        $service = VirtualDomainsService::getInstance();
        $settings = $service->getExtensionConfig($service->getCurrentDomainOrFail(), 'metadata', null, []);
        $config = Factory::getConfig();

        foreach (['metadesc' => 'MetaDesc', 'robots' => 'robots', 'metarights' => 'MetaRights'] as $name => $option) {
            $value = $settings[$name] ?? null;
            if ($value === null || (is_string($value) && trim($value) === '')) {
                continue;
            }
            if (!is_string($value)) {
                throw new \UnexpectedValueException('Invalid Virtual Domain metadata setting: ' . $name);
            }
            $config->set($option, $value);
        }

        foreach (['metaauthor' => 'MetaAuthor', 'metaversion' => 'MetaVersion'] as $name => $option) {
            $value = $settings[$name] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            if (!in_array($value, ['0', '1', 0, 1, false, true], true)) {
                throw new \UnexpectedValueException('Invalid Virtual Domain metadata setting: ' . $name);
            }
            $config->set($option, (int) $value);
        }
    }
}
