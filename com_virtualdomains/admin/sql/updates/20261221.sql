DROP TEMPORARY TABLE IF EXISTS `#__virtualdomains_settings_guard`;
CREATE TEMPORARY TABLE `#__virtualdomains_settings_guard` (`guard` INT NOT NULL PRIMARY KEY);
INSERT INTO `#__virtualdomains_settings_guard` VALUES (1);

-- Abort before changing data if JSON or an existing plugin namespace is incompatible.
INSERT INTO `#__virtualdomains_settings_guard`
SELECT 1 FROM `#__virtualdomains`
WHERE `params` IS NOT NULL AND TRIM(`params`) <> ''
    AND CASE WHEN JSON_VALID(`params`) THEN
        JSON_TYPE(`params`) NOT IN ('OBJECT', 'ARRAY')
        OR (
            JSON_CONTAINS_PATH(`params`, 'one', '$.fromname', '$.mailfrom', '$.metadesc', '$.robots')
            AND (
                (JSON_CONTAINS_PATH(`params`, 'one', '$.plugins')
                    AND JSON_TYPE(JSON_EXTRACT(`params`, '$.plugins')) <> 'OBJECT')
                OR (JSON_CONTAINS_PATH(`params`, 'one', '$.plugins.mail')
                    AND JSON_TYPE(JSON_EXTRACT(`params`, '$.plugins.mail')) <> 'OBJECT')
                OR (JSON_CONTAINS_PATH(`params`, 'one', '$.plugins.metadata')
                    AND JSON_TYPE(JSON_EXTRACT(`params`, '$.plugins.metadata')) <> 'OBJECT')
                OR (JSON_CONTAINS_PATH(`params`, 'all', '$.fromname', '$.plugins.mail.fromname')
                    AND NOT (JSON_UNQUOTE(JSON_EXTRACT(`params`, '$.fromname')) <=> JSON_UNQUOTE(JSON_EXTRACT(`params`, '$.plugins.mail.fromname'))))
                OR (JSON_CONTAINS_PATH(`params`, 'all', '$.mailfrom', '$.plugins.mail.mailfrom')
                    AND NOT (JSON_UNQUOTE(JSON_EXTRACT(`params`, '$.mailfrom')) <=> JSON_UNQUOTE(JSON_EXTRACT(`params`, '$.plugins.mail.mailfrom'))))
                OR (JSON_CONTAINS_PATH(`params`, 'all', '$.metadesc', '$.plugins.metadata.metadesc')
                    AND NOT (JSON_UNQUOTE(JSON_EXTRACT(`params`, '$.metadesc')) <=> JSON_UNQUOTE(JSON_EXTRACT(`params`, '$.plugins.metadata.metadesc'))))
                OR (JSON_CONTAINS_PATH(`params`, 'all', '$.robots', '$.plugins.metadata.robots')
                    AND NOT (JSON_UNQUOTE(JSON_EXTRACT(`params`, '$.robots')) <=> JSON_UNQUOTE(JSON_EXTRACT(`params`, '$.plugins.metadata.robots'))))
            )
        )
    ELSE 1 END
LIMIT 1;

UPDATE `#__virtualdomains`
SET `params` = JSON_SET(`params`, '$.plugins', JSON_OBJECT())
WHERE JSON_VALID(`params`)
    AND JSON_CONTAINS_PATH(`params`, 'one', '$.fromname', '$.mailfrom', '$.metadesc', '$.robots')
    AND NOT JSON_CONTAINS_PATH(`params`, 'one', '$.plugins');

UPDATE `#__virtualdomains`
SET `params` = JSON_SET(`params`, '$.plugins.mail', JSON_OBJECT())
WHERE JSON_VALID(`params`) AND JSON_CONTAINS_PATH(`params`, 'one', '$.fromname', '$.mailfrom')
    AND NOT JSON_CONTAINS_PATH(`params`, 'one', '$.plugins.mail');

UPDATE `#__virtualdomains`
SET `params` = JSON_SET(`params`, '$.plugins.metadata', JSON_OBJECT())
WHERE JSON_VALID(`params`) AND JSON_CONTAINS_PATH(`params`, 'one', '$.metadesc', '$.robots')
    AND NOT JSON_CONTAINS_PATH(`params`, 'one', '$.plugins.metadata');

UPDATE `#__virtualdomains`
SET `params` = JSON_REMOVE(JSON_INSERT(`params`, '$.plugins.mail.fromname', JSON_EXTRACT(`params`, '$.fromname')), '$.fromname')
WHERE JSON_VALID(`params`) AND JSON_CONTAINS_PATH(`params`, 'one', '$.fromname');

UPDATE `#__virtualdomains`
SET `params` = JSON_REMOVE(JSON_INSERT(`params`, '$.plugins.mail.mailfrom', JSON_EXTRACT(`params`, '$.mailfrom')), '$.mailfrom')
WHERE JSON_VALID(`params`) AND JSON_CONTAINS_PATH(`params`, 'one', '$.mailfrom');

UPDATE `#__virtualdomains`
SET `params` = JSON_REMOVE(JSON_INSERT(`params`, '$.plugins.metadata.metadesc', JSON_EXTRACT(`params`, '$.metadesc')), '$.metadesc')
WHERE JSON_VALID(`params`) AND JSON_CONTAINS_PATH(`params`, 'one', '$.metadesc');

UPDATE `#__virtualdomains`
SET `params` = JSON_REMOVE(JSON_INSERT(`params`, '$.plugins.metadata.robots', JSON_EXTRACT(`params`, '$.robots')), '$.robots')
WHERE JSON_VALID(`params`) AND JSON_CONTAINS_PATH(`params`, 'one', '$.robots');

DROP TEMPORARY TABLE `#__virtualdomains_settings_guard`;
