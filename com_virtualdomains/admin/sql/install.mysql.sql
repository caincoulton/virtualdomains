CREATE TABLE IF NOT EXISTS `#__virtualdomains` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `domain` varchar(200) NOT NULL,
  `menuid` int(11) NOT NULL DEFAULT 0,
  `template` varchar(100) NOT NULL,
  `template_style_id` int(11) NOT NULL,
  `params` text NOT NULL,
  `language_roots` longtext DEFAULT NULL,
  `state` tinyint(3) NOT NULL DEFAULT 0,
  `checked_out` int(11) DEFAULT NULL,
  `checked_out_time` datetime DEFAULT NULL,
  `vdroot_menuid` int(11) DEFAULT NULL,
  `custom_config` text DEFAULT NULL,
  PRIMARY KEY (`id`)
);
