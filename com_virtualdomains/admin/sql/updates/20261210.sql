DROP TABLE IF EXISTS #__virtualdomain_menu;
DROP TABLE IF EXISTS #__virtualdomain_params;

RENAME TABLE #__virtualdomain TO #__virtualdomains;

ALTER TABLE #__virtualdomains DROP COLUMN `home`;
ALTER TABLE #__virtualdomains DROP COLUMN `viewlevel`;
ALTER TABLE #__virtualdomains DROP COLUMN `ordering`;

ALTER TABLE #__virtualdomains CHANGE `published` `state` tinyint(3) DEFAULT 0 NOT NULL;
