<?php

namespace Joomla\Plugin\Virtualdomains\Mail\Rule;

defined('_JEXEC') or die;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\Plugin\Virtualdomains\Mail\Service\MailTransport;
use Joomla\Registry\Registry;

final class VirtualdomainsMailTransportRule extends FormRule
{
    public function test(\SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        $settings = $input ? $input->get($group, []) : [];
        if ($settings instanceof \stdClass) {
            $settings = get_object_vars($settings);
        }
        if (!is_array($settings)) {
            return false;
        }
        $settings['mailer'] = $value ?? '';
        try {
            MailTransport::overrides($settings);
        } catch (\UnexpectedValueException $exception) {
            return false;
        }

        return true;
    }
}
