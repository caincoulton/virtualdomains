-- This fixture is loaded only into the dedicated vd-regression DDEV database.
UPDATE vdtest_languages SET published = 1 WHERE lang_code = 'fr-FR';
UPDATE vdtest_extensions SET enabled = 1, ordering = 1,
  params = '{"remove_default_prefix":1,"item_associations":0,"automatic_change":0,"detect_browser":0}'
  WHERE element = 'languagefilter' AND folder = 'system';
UPDATE vdtest_extensions SET enabled = 1, ordering = 10
  WHERE element = 'virtualdomains' AND folder = 'system';
UPDATE vdtest_modules SET published = 0 WHERE client_id = 0;
UPDATE vdtest_menu SET rgt = 86 WHERE id = 1;
SET @vd_component = (SELECT extension_id FROM vdtest_extensions WHERE element = 'com_virtualdomains' AND type = 'component');
SET @content_component = (SELECT extension_id FROM vdtest_extensions WHERE element = 'com_content' AND type = 'component');

INSERT INTO vdtest_content
  (id, title, alias, introtext, `fulltext`, state, catid, created, modified, images, urls, attribs, metadesc, access, metadata, language)
VALUES
  (201, 'Alpha Home Marker', 'alpha-home', 'Alpha Home Marker', '', 1, 2, NOW(), NOW(), '{}', '{}', '{}', '', 1, '{}', '*'),
  (202, 'Alpha Page Marker', 'alpha-page', 'Alpha Page Marker', '', 1, 2, NOW(), NOW(), '{}', '{}', '{}', '', 1, '{}', '*'),
  (203, 'Alpha Deep Marker', 'alpha-deep', 'Alpha Deep Marker', '', 1, 2, NOW(), NOW(), '{}', '{}', '{}', '', 1, '{}', '*'),
  (204, 'Beta Home Marker', 'beta-home', 'Beta Home Marker', '', 1, 2, NOW(), NOW(), '{}', '{}', '{}', '', 1, '{}', '*'),
  (205, 'Beta Page Marker', 'beta-page', 'Beta Page Marker', '', 1, 2, NOW(), NOW(), '{}', '{}', '{}', '', 1, '{}', '*'),
  (206, 'English Home Marker', 'english-home', 'English Home Marker', '', 1, 2, NOW(), NOW(), '{}', '{}', '{}', '', 1, '{}', 'en-GB'),
  (207, 'English Page Marker', 'english-page', 'English Page Marker', '', 1, 2, NOW(), NOW(), '{}', '{}', '{}', '', 1, '{}', 'en-GB'),
  (208, 'French Home Marker', 'french-home', 'French Home Marker', '', 1, 2, NOW(), NOW(), '{}', '{}', '{}', '', 1, '{}', 'fr-FR'),
  (209, 'French Page Marker', 'french-page', 'French Page Marker', '', 1, 2, NOW(), NOW(), '{}', '{}', '{}', '', 1, '{}', 'fr-FR'),
  (210, 'Global Resource Marker', 'global-resource', 'Global Resource Marker', '', 1, 2, NOW(), NOW(), '{}', '{}', '{}', '', 1, '{}', '*'),
  (211, 'Blog Only Marker', 'blog-only', 'Blog Only Marker', '', 1, 2, NOW(), NOW(), '{}', '{}', '{}', '', 1, '{}', '*'),
  (212, 'Global Second Marker', 'global-second', 'Global Second Marker', '', 1, 2, NOW(), NOW(), '{}', '{}', '{}', '', 1, '{}', '*');

INSERT INTO vdtest_menu_types (menutype, title, description, client_id) VALUES
  ('vd-alpha', 'Alpha', '', 0), ('vd-beta', 'Beta', '', 0),
  ('vd-en', 'English', '', 0), ('vd-fr', 'French', '', 0),
  ('vd-global', 'Global', '', 0);

INSERT INTO vdtest_menu
  (id, menutype, title, alias, path, link, type, published, parent_id, level, component_id, access, img, params, lft, rgt, home, language, client_id)
VALUES
  (201, 'vd-alpha', 'Alpha root', 'alpha-root', 'alpha-root', 'index.php?option=com_virtualdomains&view=vdroot', 'component', 1, 1, 1, 249, 1, '', '{}', 46, 61, 0, '*', 0),
  (202, 'vd-alpha', 'Alpha home', 'home', 'alpha-root/home', 'index.php?option=com_content&view=article&id=201', 'component', 1, 201, 2, 19, 1, '', '{}', 47, 48, 0, '*', 0),
  (203, 'vd-alpha', 'Container', 'alpha-container', 'alpha-root/alpha-container', 'index.php?option=com_virtualdomains&view=vdcontainer', 'component', 1, 201, 2, 249, 1, '', '{}', 49, 58, 0, '*', 0),
  (204, 'vd-alpha', 'Alpha page', 'alpha-page', 'alpha-root/alpha-container/alpha-page', 'index.php?option=com_content&view=article&id=202', 'component', 1, 203, 3, 19, 1, '', '{}', 50, 55, 0, '*', 0),
  (205, 'vd-alpha', 'Deep page', 'deep', 'alpha-root/alpha-container/alpha-page/deep', 'index.php?option=com_content&view=article&id=203', 'component', 1, 204, 4, 19, 1, '', '{}', 51, 54, 0, '*', 0),
  (206, 'vd-alpha', 'Leaf page', 'leaf', 'alpha-root/alpha-container/alpha-page/deep/leaf', 'index.php?option=com_content&view=article&id=203', 'component', 1, 205, 5, 19, 1, '', '{}', 52, 53, 0, '*', 0),
  (207, 'vd-alpha', 'Alpha second', 'second', 'alpha-root/second', 'index.php?option=com_content&view=article&id=202', 'component', 1, 201, 2, 19, 1, '', '{}', 59, 60, 0, '*', 0),
  (210, 'vd-beta', 'Beta root', 'beta-root', 'beta-root', 'index.php?option=com_virtualdomains&view=vdroot', 'component', 1, 1, 1, 249, 1, '', '{}', 62, 67, 0, '*', 0),
  (211, 'vd-beta', 'Beta home', 'home', 'beta-root/home', 'index.php?option=com_content&view=article&id=204', 'component', 1, 210, 2, 19, 1, '', '{}', 63, 64, 0, '*', 0),
  (212, 'vd-beta', 'Beta page', 'beta-page', 'beta-root/beta-page', 'index.php?option=com_content&view=article&id=205', 'component', 1, 210, 2, 19, 1, '', '{}', 65, 66, 0, '*', 0),
  (220, 'vd-en', 'English root', 'english-root', 'english-root', 'index.php?option=com_virtualdomains&view=vdroot', 'component', 1, 1, 1, 249, 1, '', '{}', 68, 73, 0, 'en-GB', 0),
  (221, 'vd-en', 'English home', 'home', 'english-root/home', 'index.php?option=com_content&view=article&id=206', 'component', 1, 220, 2, 19, 1, '', '{}', 69, 70, 1, 'en-GB', 0),
  (222, 'vd-en', 'English page', 'english-page', 'english-root/english-page', 'index.php?option=com_content&view=article&id=207', 'component', 1, 220, 2, 19, 1, '', '{}', 71, 72, 0, 'en-GB', 0),
  (230, 'vd-fr', 'French root', 'french-root', 'french-root', 'index.php?option=com_virtualdomains&view=vdroot', 'component', 1, 1, 1, 249, 1, '', '{}', 74, 79, 0, 'fr-FR', 0),
  (231, 'vd-fr', 'French home', 'accueil', 'french-root/accueil', 'index.php?option=com_content&view=article&id=208', 'component', 1, 230, 2, 19, 1, '', '{}', 75, 76, 1, 'fr-FR', 0),
  (232, 'vd-fr', 'French page', 'french-page', 'french-root/french-page', 'index.php?option=com_content&view=article&id=209', 'component', 1, 230, 2, 19, 1, '', '{}', 77, 78, 0, 'fr-FR', 0),
  (240, 'vd-global', 'Global root', 'global-root', 'global-root', 'index.php?option=com_virtualdomains&view=vdglobal', 'component', 1, 1, 1, 249, 1, '', '{}', 80, 85, 0, '*', 0),
  (241, 'vd-global', 'Global resource', 'shared', 'global-root/shared', 'index.php?option=com_content&view=article&id=210', 'component', 1, 240, 2, 19, 1, '', '{}', 81, 82, 0, '*', 0),
  (242, 'vd-global', 'Global second', 'shared-two', 'global-root/shared-two', 'index.php?option=com_content&view=article&id=212', 'component', 1, 240, 2, 19, 1, '', '{}', 83, 84, 0, '*', 0);

UPDATE vdtest_menu SET component_id = @vd_component WHERE id IN (201, 203, 210, 220, 230, 240);
UPDATE vdtest_menu SET component_id = @content_component WHERE id IN (202, 204, 205, 206, 207, 211, 212, 221, 222, 231, 232, 241, 242);
SET @beta_end = (SELECT rgt FROM vdtest_menu WHERE id = 210);
UPDATE vdtest_menu SET lft = lft + 2 WHERE lft >= @beta_end;
UPDATE vdtest_menu SET rgt = rgt + 2 WHERE rgt >= @beta_end;
INSERT INTO vdtest_menu
  (id, menutype, title, alias, path, link, type, published, parent_id, level, component_id, access, img, params, lft, rgt, home, language, client_id)
VALUES
  (213, 'vd-beta', 'Same alias as alpha root', 'alpha-root', 'beta-root/alpha-root', 'index.php?option=com_content&view=article&id=205', 'component', 1, 210, 2, @content_component, 1, '', '{}', @beta_end, @beta_end + 1, 0, '*', 0);

SET @alpha_end = (SELECT rgt FROM vdtest_menu WHERE id = 201);
UPDATE vdtest_menu SET lft = lft + 4 WHERE lft >= @alpha_end;
UPDATE vdtest_menu SET rgt = rgt + 4 WHERE rgt >= @alpha_end;
INSERT INTO vdtest_menu
  (id, menutype, title, alias, path, link, type, published, parent_id, level, component_id, access, img, params, lft, rgt, home, language, client_id)
VALUES
  (208, 'vd-alpha', 'Blog', 'blog', 'alpha-root/blog', 'index.php?option=com_content&view=category&layout=blog&id=2', 'component', 1, 201, 2, @content_component, 1, '', '{"num_intro_articles":20}', @alpha_end, @alpha_end + 1, 0, '*', 0),
  (209, 'vd-alpha', 'Page alias', 'page-alias', 'alpha-root/page-alias', 'index.php?Itemid=204', 'alias', 1, 201, 2, 0, 1, '', '{"aliasoptions":"204"}', @alpha_end + 2, @alpha_end + 3, 0, '*', 0);

DELETE FROM vdtest_virtualdomains WHERE id = 1;
INSERT INTO vdtest_virtualdomains (domain, menuid, template, template_style_id, params, language_roots, state)
VALUES
  ('vd-alpha.ddev.site', 202, '', 0, '{}', '{"language_roots0":{"vdroot_menuid":201,"home_menuid":202}}', 1),
  ('vd-beta.ddev.site', 211, '', 0, '{}', '{"language_roots0":{"vdroot_menuid":210,"home_menuid":211}}', 1),
  ('vd-multi.ddev.site', 221, '', 0, '{}', '{"language_roots0":{"vdroot_menuid":220,"home_menuid":221},"language_roots1":{"vdroot_menuid":230,"home_menuid":231}}', 1);

INSERT INTO vdtest_modules
  (id, title, ordering, position, published, module, access, showtitle, params, client_id, language)
VALUES
  (201, 'Alpha menu', 1, 'sidebar-right', 1, 'mod_menu', 1, 1, '{"menutype":"vd-alpha","startLevel":"1","endLevel":"0","showAllChildren":"1","cache":"0"}', 0, '*'),
  (202, 'Beta menu', 1, 'sidebar-right', 1, 'mod_menu', 1, 1, '{"menutype":"vd-beta","startLevel":"1","endLevel":"0","showAllChildren":"1","cache":"0"}', 0, '*'),
  (203, 'English menu', 1, 'sidebar-right', 1, 'mod_menu', 1, 1, '{"menutype":"vd-en","startLevel":"1","endLevel":"0","showAllChildren":"1","cache":"0"}', 0, 'en-GB'),
  (204, 'French menu', 1, 'sidebar-right', 1, 'mod_menu', 1, 1, '{"menutype":"vd-fr","startLevel":"1","endLevel":"0","showAllChildren":"1","cache":"0"}', 0, 'fr-FR'),
  (205, 'Language switcher', 2, 'sidebar-right', 1, 'mod_languages', 1, 1, '{"dropdown":0,"image":0,"full_name":1}', 0, '*');
INSERT INTO vdtest_modules_menu (moduleid, menuid) VALUES
  (201, 202), (201, 204), (201, 205), (201, 206), (201, 207), (201, 208), (201, 209),
  (202, 211), (202, 212), (202, 213),
  (203, 221), (203, 222), (204, 231), (204, 232),
  (205, 221), (205, 222), (205, 231), (205, 232);
