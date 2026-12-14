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
