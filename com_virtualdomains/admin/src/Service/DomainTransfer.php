<?php

namespace Janguo\Component\VirtualDomains\Administrator\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use VirtualDomains\Service\VirtualDomainsService;

final class DomainTransfer
{
    /**
     * Create a transfer service for the current database.
     *
     * @param DatabaseInterface $db Joomla database connection.
     */
    public function __construct(private DatabaseInterface $db)
    {
    }

    /**
     * Export domain settings with portable menu and template references.
     *
     * @return string JSON export document.
     */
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
                'language_roots' => $roots,
                'template_style' => (int) $row->template_style_id ? $this->exportStyle((int) $row->template_style_id) : null,
            ];
        }

        return json_encode(['format' => 'virtualdomains', 'version' => 1, 'domains' => $domains], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * Validate and atomically import a domain export.
     *
     * @param string $json JSON export document.
     * @return int Number of imported domains.
     */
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
                || !array_key_exists('params', $domain)
                || !array_key_exists('template_style', $domain)) {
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
                'params' => $this->encodeJson($this->migrateLegacyParams($document->domains[$index]->params), 'params', false),
                'language_roots' => $languageRoots,
                'template_style_id' => $style ? (int) $style->id : 0,
                'template' => $style ? $style->template : '',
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

    /**
     * Move settings from older exports into their plugin namespaces.
     *
     * @param mixed $params Decoded domain parameters.
     * @return mixed Migrated parameters.
     */
    private function migrateLegacyParams(mixed $params): mixed
    {
        if (!is_object($params)) {
            return $params;
        }
        foreach (['fromname' => 'mail', 'mailfrom' => 'mail', 'metadesc' => 'metadata', 'robots' => 'metadata'] as $name => $plugin) {
            if (!property_exists($params, $name)) {
                continue;
            }
            if (!property_exists($params, 'plugins')) {
                $params->plugins = new \stdClass();
            }
            if (!is_object($params->plugins)) {
                throw new \UnexpectedValueException('Invalid Virtual Domain plugin configuration.');
            }
            if (!property_exists($params->plugins, $plugin)) {
                $params->plugins->$plugin = new \stdClass();
            }
            $settings = $params->plugins->$plugin;
            if (!is_object($settings)) {
                throw new \UnexpectedValueException('Invalid Virtual Domain plugin namespace: ' . $plugin);
            }
            if (property_exists($settings, $name) && $settings->$name !== $params->$name) {
                throw new \UnexpectedValueException('Conflicting Virtual Domain setting: ' . $name);
            }
            $settings->$name = $params->$name;
            unset($params->$name);
        }

        return $params;
    }

    /**
     * Decode the stored language-root collection.
     *
     * @param string|null $value Stored JSON.
     * @return array Decoded language roots.
     */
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

    /**
     * Decode a stored JSON field for export.
     *
     * @param string|null $value Stored JSON.
     * @param string $field Field name for error reporting.
     * @return mixed Decoded JSON value.
     */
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

    /**
     * Validate and encode a JSON field for storage.
     *
     * @param mixed $value Decoded value.
     * @param string $field Field name for error reporting.
     * @param bool $nullable Whether null is permitted.
     * @return string|null Encoded JSON or null.
     */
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

    /**
     * Convert a menu ID to a portable reference.
     *
     * @param mixed $id Site menu item ID.
     * @return array Menu type, path and language.
     */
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

    /**
     * Resolve a portable menu reference on this installation.
     *
     * @param mixed $reference Menu type, path and language.
     * @return int Matching site menu item ID.
     */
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

    /**
     * Convert a template style ID to a portable reference.
     *
     * @param int $id Site template style ID.
     * @return array Template name and style title.
     */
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

    /**
     * Resolve a portable template style reference.
     *
     * @param mixed $reference Template name and style title.
     * @return object Matching style ID and template.
     */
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
