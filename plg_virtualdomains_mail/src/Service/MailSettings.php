<?php

namespace Joomla\Plugin\Virtualdomains\Mail\Service;

defined('_JEXEC') or die;

final class MailSettings
{
    /**
     * Return the configured domain overrides.
     *
     * @param array $settings Domain mail settings.
     * @return array Joomla configuration overrides.
     */
    public static function overrides(array $settings): array
    {
        $overrides = MailTransport::overrides($settings);
        foreach (['mailfrom', 'fromname', 'replyto', 'replytoname', 'mailonline'] as $name) {
            $value = $settings[$name] ?? null;
            if ($value === null || $value === '' || (is_string($value) && trim($value) === '')) {
                continue;
            }
            if (!is_string($value) && !is_int($value) && !is_bool($value)) {
                throw new \UnexpectedValueException('Invalid Virtual Domain mail setting: ' . $name);
            }
            $choice = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            if ($name === 'mailonline' && !in_array($choice, ['0', '1'], true)) {
                throw new \UnexpectedValueException('Invalid Virtual Domain mail setting: ' . $name);
            }
            $overrides[$name] = $value;
        }

        return $overrides;
    }
}
