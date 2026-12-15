ALTER TABLE `#__virtualdomains`
ADD COLUMN `language_roots` LONGTEXT NULL
AFTER `params`;

UPDATE `#__virtualdomains`
SET `language_roots` = JSON_OBJECT(
    'language_roots0',
    JSON_OBJECT(
        'vdroot_menuid', `vdroot_menuid`,
        'home_menuid', `menuid`
    )
);