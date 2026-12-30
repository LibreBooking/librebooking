-- Custom attributes get an optional description, shown as a help tooltip next
-- to the attribute. Only add the column if it is missing, so that this script
-- stays safe to run again.
SET @attribute_has_description := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'custom_attributes'
        AND COLUMN_NAME = 'description'
);
SET @attribute_sql := IF(
    @attribute_has_description = 0,
    'ALTER TABLE `custom_attributes` ADD COLUMN `description` TEXT DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt FROM @attribute_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Where a custom attribute applies moves into its own table: one row per
-- condition id, by case and dimension (user, resource, resource_type,
-- schedule). An attribute applies when any of its cases applies, and a case
-- applies when all its conditions hold.
-- It replaces custom_attribute_entities and the secondary columns.
CREATE TABLE IF NOT EXISTS `custom_attribute_scope` (
  `custom_attribute_id` mediumint(8) unsigned NOT NULL,
  `case_no` tinyint unsigned NOT NULL DEFAULT 0,
  `dimension` varchar(20) NOT NULL,
  `entity_id` mediumint(8) unsigned NOT NULL,
  PRIMARY KEY (`custom_attribute_id`, `case_no`, `dimension`, `entity_id`),
  CONSTRAINT `custom_attribute_scope_attribute` FOREIGN KEY (`custom_attribute_id`)
    REFERENCES `custom_attributes` (`custom_attribute_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4;

-- A table from an earlier run of this script has no case column. Its
-- entries become case 0, and the case becomes part of the primary key. The
-- cleanup of limit entries further down needs the column.
SET @attribute_has_case := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'custom_attribute_scope'
        AND COLUMN_NAME = 'case_no'
);
SET @attribute_sql := IF(
    @attribute_has_case = 0,
    'ALTER TABLE `custom_attribute_scope`
        ADD COLUMN `case_no` tinyint unsigned NOT NULL DEFAULT 0 AFTER `custom_attribute_id`,
        DROP PRIMARY KEY,
        ADD PRIMARY KEY (`custom_attribute_id`, `case_no`, `dimension`, `entity_id`)',
    'SELECT 1'
);
PREPARE stmt FROM @attribute_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Entity ids of user, resource and resource type attributes. A single 0
-- applied everywhere in the old code, so a 0 is not copied.
SET @attribute_has_entities := (
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'custom_attribute_entities'
);
SET @attribute_sql := IF(
    @attribute_has_entities = 1,
    'INSERT IGNORE INTO `custom_attribute_scope` (`custom_attribute_id`, `dimension`, `entity_id`)
        SELECT `e`.`custom_attribute_id`,
            CASE `a`.`attribute_category` WHEN 2 THEN ''user'' WHEN 4 THEN ''resource'' ELSE ''resource_type'' END,
            `e`.`entity_id`
        FROM `custom_attribute_entities` `e`
        INNER JOIN `custom_attributes` `a` ON `a`.`custom_attribute_id` = `e`.`custom_attribute_id`
        WHERE `a`.`attribute_category` IN (2, 4, 5) AND `e`.`entity_id` > 0',
    'SELECT 1'
);
PREPARE stmt FROM @attribute_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @attribute_sql := IF(@attribute_has_entities = 1, 'DROP TABLE `custom_attribute_entities`', 'SELECT 1');
PREPARE stmt FROM @attribute_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- The secondary scope of reservation attributes, stored as comma-separated
-- ids. The numbers 1 to 1000 pick each id out of the list. Only ids from 1
-- to the column maximum 16777215 are kept. A list without any such id
-- leaves the attribute without a limit.
SET @attribute_has_secondary := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'custom_attributes'
        AND COLUMN_NAME = 'secondary_entity_ids'
);
SET @attribute_sql := IF(
    @attribute_has_secondary = 1,
    'INSERT IGNORE INTO `custom_attribute_scope` (`custom_attribute_id`, `dimension`, `entity_id`)
        SELECT `a`.`custom_attribute_id`,
            CASE `a`.`secondary_category` WHEN 2 THEN ''user'' WHEN 4 THEN ''resource'' ELSE ''resource_type'' END,
            CAST(TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(`a`.`secondary_entity_ids`, '','', `n`.`n`), '','', -1)) AS UNSIGNED)
        FROM `custom_attributes` `a`
        INNER JOIN (
            SELECT `d1`.`d` + 10 * `d2`.`d` + 100 * `d3`.`d` + 1 AS `n`
            FROM (SELECT 0 AS `d` UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) `d1`
            CROSS JOIN (SELECT 0 AS `d` UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) `d2`
            CROSS JOIN (SELECT 0 AS `d` UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) `d3`
        ) `n` ON `n`.`n` <= 1 + LENGTH(`a`.`secondary_entity_ids`) - LENGTH(REPLACE(`a`.`secondary_entity_ids`, '','', ''''))
        WHERE `a`.`attribute_category` = 1
            AND `a`.`secondary_category` IN (2, 4, 5)
            AND TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(`a`.`secondary_entity_ids`, '','', `n`.`n`), '','', -1)) REGEXP ''^[1-9][0-9]{0,7}$''
            AND CAST(TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(`a`.`secondary_entity_ids`, '','', `n`.`n`), '','', -1)) AS UNSIGNED) <= 16777215',
    'SELECT 1'
);
PREPARE stmt FROM @attribute_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @attribute_sql := IF(
    @attribute_has_secondary = 1,
    'ALTER TABLE `custom_attributes` DROP COLUMN `secondary_category`, DROP COLUMN `secondary_entity_ids`',
    'SELECT 1'
);
PREPARE stmt FROM @attribute_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Who may see and change a value: everyone, the owner, or admins.
-- Private only ever applied to reservation attributes.
SET @attribute_has_levels := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'custom_attributes'
        AND COLUMN_NAME = 'view_level'
);
SET @attribute_sql := IF(
    @attribute_has_levels = 0,
    'ALTER TABLE `custom_attributes`
        ADD COLUMN `view_level` varchar(10) NOT NULL DEFAULT ''everyone'',
        ADD COLUMN `edit_level` varchar(10) NOT NULL DEFAULT ''owner''',
    'SELECT 1'
);
PREPARE stmt FROM @attribute_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @attribute_has_flags := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'custom_attributes'
        AND COLUMN_NAME = 'admin_only'
);
SET @attribute_sql := IF(
    @attribute_has_flags = 1,
    'UPDATE `custom_attributes` SET
        `view_level` = CASE WHEN `admin_only` = 1 THEN ''admin''
            WHEN `is_private` = 1 AND `attribute_category` = 1 THEN ''owner'' ELSE ''everyone'' END,
        `edit_level` = CASE WHEN `admin_only` = 1 THEN ''admin'' ELSE ''owner'' END',
    'SELECT 1'
);
PREPARE stmt FROM @attribute_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @attribute_sql := IF(
    @attribute_has_flags = 1,
    'ALTER TABLE `custom_attributes` DROP COLUMN `admin_only`, DROP COLUMN `is_private`',
    'SELECT 1'
);
PREPARE stmt FROM @attribute_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- A blank attribute value means no value, so blank rows are removed.
DELETE FROM `custom_attribute_values` WHERE TRIM(`attribute_value`) = '';

-- Values whose user, resource, resource type or reservation are gone.
-- They were not deleted with their entity before.
DELETE `v` FROM `custom_attribute_values` `v`
LEFT JOIN `users` `e` ON `e`.`user_id` = `v`.`entity_id`
WHERE `v`.`attribute_category` = 2 AND `e`.`user_id` IS NULL;
DELETE `v` FROM `custom_attribute_values` `v`
LEFT JOIN `resources` `e` ON `e`.`resource_id` = `v`.`entity_id`
WHERE `v`.`attribute_category` = 4 AND `e`.`resource_id` IS NULL;
DELETE `v` FROM `custom_attribute_values` `v`
LEFT JOIN `resource_types` `e` ON `e`.`resource_type_id` = `v`.`entity_id`
WHERE `v`.`attribute_category` = 5 AND `e`.`resource_type_id` IS NULL;
DELETE `v` FROM `custom_attribute_values` `v`
LEFT JOIN `reservation_series` `e` ON `e`.`series_id` = `v`.`entity_id`
WHERE `v`.`attribute_category` = 1 AND `e`.`series_id` IS NULL;

-- Limit entries whose user, resource or resource type is gone. Each case of
-- an attribute keeps one entry per dimension, so that its limit matches
-- nobody instead of becoming empty, which would mean everywhere. If a case
-- has entries that still exist, all missing ones go, otherwise the highest
-- id stays.
DELETE `s` FROM `custom_attribute_scope` `s`
INNER JOIN (
    SELECT `k`.`custom_attribute_id`, `k`.`case_no`,
        SUM(`e`.`user_id` IS NOT NULL) AS `existing`,
        MAX(IF(`e`.`user_id` IS NULL, `k`.`entity_id`, NULL)) AS `kept`
    FROM `custom_attribute_scope` `k`
    LEFT JOIN `users` `e` ON `e`.`user_id` = `k`.`entity_id`
    WHERE `k`.`dimension` = 'user'
    GROUP BY `k`.`custom_attribute_id`, `k`.`case_no`
) `m` ON `m`.`custom_attribute_id` = `s`.`custom_attribute_id` AND `m`.`case_no` = `s`.`case_no`
LEFT JOIN `users` `e` ON `e`.`user_id` = `s`.`entity_id`
WHERE `s`.`dimension` = 'user' AND `e`.`user_id` IS NULL
    AND (`m`.`existing` > 0 OR `s`.`entity_id` <> `m`.`kept`);
DELETE `s` FROM `custom_attribute_scope` `s`
INNER JOIN (
    SELECT `k`.`custom_attribute_id`, `k`.`case_no`,
        SUM(`e`.`resource_id` IS NOT NULL) AS `existing`,
        MAX(IF(`e`.`resource_id` IS NULL, `k`.`entity_id`, NULL)) AS `kept`
    FROM `custom_attribute_scope` `k`
    LEFT JOIN `resources` `e` ON `e`.`resource_id` = `k`.`entity_id`
    WHERE `k`.`dimension` = 'resource'
    GROUP BY `k`.`custom_attribute_id`, `k`.`case_no`
) `m` ON `m`.`custom_attribute_id` = `s`.`custom_attribute_id` AND `m`.`case_no` = `s`.`case_no`
LEFT JOIN `resources` `e` ON `e`.`resource_id` = `s`.`entity_id`
WHERE `s`.`dimension` = 'resource' AND `e`.`resource_id` IS NULL
    AND (`m`.`existing` > 0 OR `s`.`entity_id` <> `m`.`kept`);
DELETE `s` FROM `custom_attribute_scope` `s`
INNER JOIN (
    SELECT `k`.`custom_attribute_id`, `k`.`case_no`,
        SUM(`e`.`resource_type_id` IS NOT NULL) AS `existing`,
        MAX(IF(`e`.`resource_type_id` IS NULL, `k`.`entity_id`, NULL)) AS `kept`
    FROM `custom_attribute_scope` `k`
    LEFT JOIN `resource_types` `e` ON `e`.`resource_type_id` = `k`.`entity_id`
    WHERE `k`.`dimension` = 'resource_type'
    GROUP BY `k`.`custom_attribute_id`, `k`.`case_no`
) `m` ON `m`.`custom_attribute_id` = `s`.`custom_attribute_id` AND `m`.`case_no` = `s`.`case_no`
LEFT JOIN `resource_types` `e` ON `e`.`resource_type_id` = `s`.`entity_id`
WHERE `s`.`dimension` = 'resource_type' AND `e`.`resource_type_id` IS NULL
    AND (`m`.`existing` > 0 OR `s`.`entity_id` <> `m`.`kept`);
