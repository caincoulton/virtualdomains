<?php

namespace VirtualDomains\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Helper\MediaHelper;
use Joomla\CMS\Uri\Uri;

final class MediaUrl
{
    public static function absolute(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (!is_string($value)) {
            throw new \UnexpectedValueException('Invalid Virtual Domain image value.');
        }

        $path = trim(MediaHelper::getCleanMediaFieldValue($value));
        if ($path === '') {
            return '';
        }
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $path) || str_starts_with($path, '//')) {
            throw new \UnexpectedValueException('Invalid Virtual Domain image URL.');
        }
        if (preg_match('~^https?://~i', $path)) {
            if (!filter_var($path, FILTER_VALIDATE_URL)) {
                throw new \UnexpectedValueException('Invalid Virtual Domain image URL.');
            }
            return $path;
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $path)) {
            throw new \UnexpectedValueException('Invalid Virtual Domain image URL scheme.');
        }

        return Uri::root() . ltrim($path, '/');
    }
}
