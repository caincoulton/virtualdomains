<?php

namespace Joomla\Plugin\Virtualdomains\Analytics\Rule;

defined('_JEXEC') or die;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\Registry\Registry;
use Joomla\Plugin\Virtualdomains\Analytics\Extension\Analytics;

final class TrackingIdRule extends FormRule
{
    public function test(\SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        return is_string($value) && Analytics::isValidId((string) $element['name'], $value);
    }
}
