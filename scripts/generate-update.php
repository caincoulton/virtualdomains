<?php

declare(strict_types=1);

if ($argc !== 2 || !preg_match('/^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$/D', $argv[1])) {
    fwrite(STDERR, "Usage: php scripts/generate-update.php vMAJOR.MINOR.PATCH\n");
    exit(1);
}

$version = substr($argv[1], 1);
$manifest = simplexml_load_file(__DIR__ . '/../pkg_virtualdomains.xml');
if ($manifest === false || (string) $manifest->version !== $version) {
    fwrite(STDERR, "The release tag must match the package manifest version.\n");
    exit(1);
}

$base = 'https://github.com/caincoulton/virtualdomains/releases';
$tag = $argv[1];
echo <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<updates>
    <update>
        <name>Virtual Domains</name>
        <description>Multi Domain Support for Joomla</description>
        <element>pkg_virtualdomains</element>
        <type>package</type>
        <client>site</client>
        <version>$version</version>
        <infourl title="Virtual Domains $version">$base/tag/$tag</infourl>
        <downloads>
            <downloadurl type="full" format="zip">$base/download/$tag/pkg_virtualdomains-$version.zip</downloadurl>
        </downloads>
        <tags><tag>stable</tag></tags>
        <maintainer>Cain Coulton</maintainer>
        <maintainerurl>https://github.com/caincoulton/virtualdomains</maintainerurl>
        <php_minimum>8.0.0</php_minimum>
        <targetplatform name="joomla" version="(4|5|6)\.[0-9]+" />
    </update>
</updates>
XML;
