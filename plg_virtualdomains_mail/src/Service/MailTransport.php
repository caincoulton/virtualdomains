<?php

namespace Joomla\Plugin\Virtualdomains\Mail\Service;

defined('_JEXEC') or die;

final class MailTransport
{
    /**
     * Return the complete transport override, or an empty array for the global transport.
     *
     * @param array $settings Domain mail settings.
     * @return array Transport settings.
     */
    public static function overrides(array $settings): array
    {
        $mailer = $settings['mailer'] ?? '';
        if ($mailer === '') {
            return [];
        }
        if (!is_string($mailer) || !in_array($mailer, ['mail', 'sendmail', 'smtp'], true)) {
            throw new \UnexpectedValueException('Invalid Virtual Domain mail setting: mailer');
        }

        $overrides = ['mailer' => $mailer];
        if ($mailer === 'sendmail') {
            $fields = ['sendmail'];
        } elseif ($mailer === 'smtp') {
            $fields = ['smtphost', 'smtpport', 'smtpsecure', 'smtpauth', 'smtpuser', 'smtppass'];
        } else {
            return $overrides;
        }

        foreach ($fields as $name) {
            $value = $settings[$name] ?? '';
            if (!is_string($value) && !is_int($value) && !is_bool($value)) {
                throw new \UnexpectedValueException('Invalid Virtual Domain mail setting: ' . $name);
            }
            $value = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            if (in_array($name, ['sendmail', 'smtphost'], true) && trim($value) === '') {
                throw new \UnexpectedValueException('Missing Virtual Domain mail setting: ' . $name);
            }
            if ($name === 'smtpport' && (!ctype_digit($value) || (int) $value < 1 || (int) $value > 65535)) {
                throw new \UnexpectedValueException('Invalid Virtual Domain mail setting: ' . $name);
            }
            if (($name === 'smtpsecure' && !in_array($value, ['none', 'ssl', 'tls'], true))
                || ($name === 'smtpauth' && !in_array($value, ['0', '1'], true))) {
                throw new \UnexpectedValueException('Invalid Virtual Domain mail setting: ' . $name);
            }
            $overrides[$name] = $value;
        }

        if ($mailer === 'smtp' && $overrides['smtpauth'] === '1'
            && (trim($overrides['smtpuser']) === '' || $overrides['smtppass'] === '')) {
            throw new \UnexpectedValueException('Missing Virtual Domain SMTP credentials.');
        }

        return $overrides;
    }
}
