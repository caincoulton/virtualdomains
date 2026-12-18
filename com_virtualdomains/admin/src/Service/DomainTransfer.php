<?php

namespace Janguo\Component\VirtualDomains\Administrator\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use VirtualDomains\Service\VirtualDomainsService;

final class DomainTransfer
{
    public function __construct(private DatabaseInterface $db)
    {
    }

    public function export(): string
    {
        $query = $this->db->getQuery(true)->select('*')
            ->from($this->db->quoteName('#__virtualdomains'))->order($this->db->quoteName('id'));
        $domains = [];

        foreach ($this->db->setQuery($query)->loadObjectList() as $row) {
            $roots = $this->decodeRoots($row->language_roots);
            foreach ($roots as &$root) {
                $root['vdroot_menuid'] = $this->exportMenu($root['vdroot_menuid'] ?? null);
                $root['home_menuid'] = $this->exportMenu($root['home_menuid'] ?? null);
            }
            unset($root);

            $domains[] = [
                'domain' => $row->domain,
                'state' => (int) $row->state,
                'params' => $this->decodeJson($row->params, 'params'),
                'custom_config' => $this->decodeJson($row->custom_config, 'custom_config'),
                'language_roots' => $roots,
                'template_style' => (int) $row->template_style_id ? $this->exportStyle((int) $row->template_style_id) : null,
                'legacy_home' => (int) $row->menuid ? $this->exportMenu($row->menuid) : null,
                'legacy_root' => (int) $row->vdroot_menuid ? $this->exportMenu($row->vdroot_menuid) : null,
            ];
        }

        return json_encode(['format' => 'virtualdomains', 'version' => 1, 'domains' => $domains], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function import(string $json): int
    {
        $document = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_object($document) || !isset($document->domains) || !is_array($document->domains)
            || !is_array($data) || ($data['format'] ?? null) !== 'virtualdomains'
            || ($data['version'] ?? null) !== 1 || !isset($data['domains']) || !is_array($data['domains'])
            || $data['domains'] !== array_values($data['domains'])) {
            throw new \UnexpectedValueException('Invalid or unsupported Virtual Domains export.');
        }

        $records = [];
        $hosts = [];
        foreach ($data['domains'] as $index => $domain) {
            if (!is_object($document->domains[$index]) || !is_array($domain)
                || !isset($domain['domain'], $domain['state'], $domain['language_roots'])
                || !is_string($domain['domain']) || strlen($domain['domain']) > 200
                || !preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?(?::[0-9]{1,5})?$/iD', $domain['domain'])
                || filter_var('http://' . $domain['domain'], FILTER_VALIDATE_URL) === false
                || !in_array($domain['state'], [-2, 0, 1], true)
                || !array_key_exists('params', $domain) || !array_key_exists('custom_config', $domain)
                || !array_key_exists('template_style', $domain)
                || !array_key_exists('legacy_home', $domain) || !array_key_exists('legacy_root', $domain)) {
                throw new \UnexpectedValueException('Invalid domain record in export.');
            }

            $key = strtolower($domain['domain']);
            if (isset($hosts[$key])) {
                throw new \UnexpectedValueException('Duplicate domain in export: ' . $domain['domain']);
            }
            $hosts[$key] = true;
            $query = $this->db->getQuery(true)->select('COUNT(*)')->from($this->db->quoteName('#__virtualdomains'))
                ->where('LOWER(' . $this->db->quoteName('domain') . ') = ' . $this->db->quote($key));
            if ((int) $this->db->setQuery($query)->loadResult() !== 0) {
                throw new \UnexpectedValueException('Domain already exists: ' . $domain['domain']);
            }

            $roots = $domain['language_roots'];
            if (!is_array($roots)) {
                throw new \UnexpectedValueException('Invalid language roots for ' . $domain['domain']);
            }
            foreach ($roots as &$root) {
                if (!is_array($root) || !isset($root['vdroot_menuid'], $root['home_menuid'])) {
                    throw new \UnexpectedValueException('Invalid language root for ' . $domain['domain']);
                }
                $root['vdroot_menuid'] = $this->importMenu($root['vdroot_menuid']);
                $root['home_menuid'] = $this->importMenu($root['home_menuid']);
            }
            unset($root);

            $languageRoots = json_encode($roots, JSON_THROW_ON_ERROR);
            if ($roots !== []) {
                VirtualDomainsService::getInstance()->getLanguageRoots((object) ['language_roots' => $languageRoots]);
            }
            $style = $domain['template_style'] === null ? null : $this->importStyle($domain['template_style']);
            $records[] = (object) [
                'domain' => $domain['domain'],
                'state' => $domain['state'],
                'params' => $this->encodeJson($document->domains[$index]->params, 'params', false),
                'custom_config' => $this->encodeJson($document->domains[$index]->custom_config, 'custom_config', true),
                'language_roots' => $languageRoots,
                'template_style_id' => $style ? (int) $style->id : 0,
                'template' => $style ? $style->template : '',
                'menuid' => $domain['legacy_home'] === null ? 0 : $this->importMenu($domain['legacy_home']),
                'vdroot_menuid' => $domain['legacy_root'] === null ? null : $this->importMenu($domain['legacy_root']),
            ];
        }

        if ($records === []) {
            return 0;
        }
        $query = $this->db->getQuery(true)->select($this->db->quoteName('ENGINE'))
            ->from($this->db->quoteName('information_schema.TABLES'))
            ->where($this->db->quoteName('TABLE_SCHEMA') . ' = DATABASE()')
            ->where($this->db->quoteName('TABLE_NAME') . ' = ' . $this->db->quote($this->db->getPrefix() . 'virtualdomains'));
        if (strtolower((string) $this->db->setQuery($query)->loadResult()) !== 'innodb') {
            throw new \RuntimeException('Import requires an InnoDB domain table for safe rollback.');
        }

        $this->db->transactionStart();
        try {
            foreach ($records as $record) {
                $this->db->insertObject('#__virtualdomains', $record);
            }
            $this->db->transactionCommit();
        } catch (\Throwable $exception) {
            $this->db->transactionRollback();
            throw $exception;
        }

        return count($records);
    }

    private function decodeRoots(?string $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        $roots = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($roots)) {
            throw new \UnexpectedValueException('Invalid domain language roots.');
        }
        foreach ($roots as $root) {
            if (!is_array($root)) {
                throw new \UnexpectedValueException('Invalid domain language root.');
            }
        }

        return $roots;
    }

    private function decodeJson(?string $value, string $field): mixed
    {
        if ($value === null || $value === '') {
            return $field === 'params' ? new \stdClass() : null;
        }
        $decoded = json_decode($value, false, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded) && !is_object($decoded)) {
            throw new \UnexpectedValueException('Invalid domain ' . $field . '.');
        }
        return $decoded;
    }

    private function encodeJson(mixed $value, string $field, bool $nullable): ?string
    {
        if ($nullable && $value === null) {
            return null;
        }
        if (!is_array($value) && !is_object($value)) {
            throw new \UnexpectedValueException('Invalid domain ' . $field . '.');
        }
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    private function exportMenu(mixed $id): array
    {
        if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id < 1) {
            throw new \UnexpectedValueException('Invalid menu item ID in domain configuration.');
        }
        $query = $this->db->getQuery(true)->select($this->db->quoteName(['menutype', 'path', 'language']))
            ->from($this->db->quoteName('#__menu'))
            ->where($this->db->quoteName('id') . ' = ' . (int) $id)
            ->where($this->db->quoteName('client_id') . ' = 0');
        $item = $this->db->setQuery($query)->loadAssoc();
        if (!$item) {
            throw new \UnexpectedValueException('Menu item not found: ' . $id);
        }
        return $item;
    }

    private function importMenu(mixed $reference): int
    {
        if (!is_array($reference) || !isset($reference['menutype'], $reference['path'], $reference['language'])
            || !is_string($reference['menutype']) || !is_string($reference['path']) || !is_string($reference['language'])
            || $reference['menutype'] === '' || $reference['path'] === '' || $reference['language'] === '') {
            throw new \UnexpectedValueException('Invalid menu item reference.');
        }
        $query = $this->db->getQuery(true)->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__menu'))->where($this->db->quoteName('client_id') . ' = 0');
        foreach (['menutype', 'path', 'language'] as $field) {
            $query->where($this->db->quoteName($field) . ' = ' . $this->db->quote($reference[$field]));
        }
        $ids = $this->db->setQuery($query)->loadColumn();
        if (count($ids) !== 1) {
            throw new \UnexpectedValueException('Menu item not found or ambiguous: ' . $reference['menutype'] . '/' . $reference['path'] . ' (' . $reference['language'] . ')');
        }
        return (int) $ids[0];
    }

    private function exportStyle(int $id): array
    {
        $query = $this->db->getQuery(true)->select($this->db->quoteName(['template', 'title']))
            ->from($this->db->quoteName('#__template_styles'))
            ->where($this->db->quoteName('id') . ' = ' . $id)->where($this->db->quoteName('client_id') . ' = 0');
        $style = $this->db->setQuery($query)->loadAssoc();
        if (!$style) {
            throw new \UnexpectedValueException('Site template style not found: ' . $id);
        }
        return $style;
    }

    private function importStyle(mixed $reference): object
    {
        if (!is_array($reference) || !isset($reference['template'], $reference['title'])
            || !is_string($reference['template']) || !is_string($reference['title'])
            || $reference['template'] === '' || $reference['title'] === '') {
            throw new \UnexpectedValueException('Invalid template style reference.');
        }
        $query = $this->db->getQuery(true)->select($this->db->quoteName(['id', 'template']))
            ->from($this->db->quoteName('#__template_styles'))->where($this->db->quoteName('client_id') . ' = 0');
        foreach (['template', 'title'] as $field) {
            $query->where($this->db->quoteName($field) . ' = ' . $this->db->quote($reference[$field]));
        }
        $styles = $this->db->setQuery($query)->loadObjectList();
        if (count($styles) !== 1) {
            throw new \UnexpectedValueException('Template style not found or ambiguous: ' . $reference['template'] . ' / ' . $reference['title']);
        }
        return $styles[0];
    }
}
