DROP TEMPORARY TABLE IF EXISTS `#__virtualdomains_menuid_migration`;
CREATE TEMPORARY TABLE `#__virtualdomains_menuid_migration` (
    `id` INT NULL UNIQUE,
    `guard` INT NULL UNIQUE,
    `menuid` INT NULL,
    `roots` LONGTEXT NULL,
    `homes` LONGTEXT NULL,
    `first_path` TEXT NULL
);
-- Duplicate guard values abort the migration before any domain data is changed.
INSERT INTO `#__virtualdomains_menuid_migration` (`guard`) VALUES (1);
INSERT INTO `#__virtualdomains_menuid_migration` (`guard`)
SELECT 1 FROM `#__virtualdomains`
WHERE `menuid` > 0 AND `language_roots` IS NOT NULL AND TRIM(`language_roots`) <> ''
    AND CASE WHEN JSON_VALID(`language_roots`)
        THEN JSON_TYPE(`language_roots`) NOT IN ('OBJECT', 'ARRAY')
        ELSE 1 END
LIMIT 1;

INSERT INTO `#__virtualdomains_menuid_migration` (`id`, `menuid`, `roots`, `homes`, `first_path`)
SELECT `id`, `menuid`, `language_roots`,
    CASE WHEN JSON_TYPE(`language_roots`) = 'ARRAY'
        THEN JSON_EXTRACT(`language_roots`, '$[*].home_menuid')
        ELSE JSON_EXTRACT(`language_roots`, '$.*.home_menuid') END,
    CASE WHEN JSON_TYPE(`language_roots`) = 'ARRAY' THEN '$[0]'
        ELSE CONCAT('$.', JSON_QUOTE(JSON_UNQUOTE(JSON_EXTRACT(JSON_KEYS(`language_roots`), '$[0]')))) END
FROM `#__virtualdomains`
WHERE `menuid` > 0 AND `language_roots` IS NOT NULL AND TRIM(`language_roots`) <> '';

UPDATE `#__virtualdomains_menuid_migration`
SET `guard` = 1
WHERE JSON_LENGTH(`roots`) > 0
    AND NOT (COALESCE(JSON_CONTAINS(`homes`, CAST(`menuid` AS CHAR)), 0)
        OR COALESCE(JSON_CONTAINS(`homes`, JSON_QUOTE(CAST(`menuid` AS CHAR))), 0))
    AND NOT (JSON_LENGTH(`roots`) = 1
        AND JSON_TYPE(JSON_EXTRACT(`roots`, `first_path`)) = 'OBJECT'
        AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`roots`, CONCAT(`first_path`, '.home_menuid'))), '') IN ('', 'null', '0'))
LIMIT 1;

UPDATE `#__virtualdomains` AS `d`
LEFT JOIN `#__virtualdomains_menuid_migration` AS `m` ON `m`.`id` = `d`.`id`
SET `d`.`language_roots` = CASE
    WHEN `m`.`roots` IS NULL OR JSON_LENGTH(`m`.`roots`) = 0 THEN
        CASE WHEN JSON_TYPE(`m`.`roots`) = 'ARRAY'
            THEN JSON_ARRAY(JSON_OBJECT('vdroot_menuid', NULL, 'home_menuid', `d`.`menuid`))
            ELSE JSON_OBJECT('language_roots0', JSON_OBJECT('vdroot_menuid', NULL, 'home_menuid', `d`.`menuid`)) END
    WHEN COALESCE(JSON_CONTAINS(`m`.`homes`, CAST(`d`.`menuid` AS CHAR)), 0)
        OR COALESCE(JSON_CONTAINS(`m`.`homes`, JSON_QUOTE(CAST(`d`.`menuid` AS CHAR))), 0)
        THEN `d`.`language_roots`
    ELSE JSON_SET(`m`.`roots`, CONCAT(`m`.`first_path`, '.home_menuid'), `d`.`menuid`)
END
WHERE `d`.`menuid` > 0;

DROP TEMPORARY TABLE `#__virtualdomains_menuid_migration`;
ALTER TABLE `#__virtualdomains` DROP COLUMN `menuid`;
