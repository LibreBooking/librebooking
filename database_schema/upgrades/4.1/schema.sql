-- The 2.8 upgrade script was changed in November 2022, after its release, to
-- give `payment_configuration` the `credit_count` key that the payment code
-- needs. A database that had already reached schema 2.8 never ran that
-- change. The changed script made it in three statements, and the installer
-- of the time recorded the version even when one of them failed, so a table
-- can also have a part of the change.
--
-- Make whatever is missing here: drop the old key column, add `credit_count`
-- and make it the primary key. A table that already has the new shape is
-- left alone, so that this script is safe to run again.
--
-- The change is one statement, so a failure leaves the table as it was. It
-- fails when the table holds more than one row with the same `credit_count`,
-- which is every row of a table that gets the column here.
SET @payment_has_old_key := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'payment_configuration'
        AND COLUMN_NAME = 'payment_configuration_id'
);
SET @payment_has_credit_count := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'payment_configuration'
        AND COLUMN_NAME = 'credit_count'
);
SET @payment_key_columns := (
    SELECT COUNT(*)
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'payment_configuration'
        AND CONSTRAINT_NAME = 'PRIMARY'
);
SET @payment_key_columns_wanted := (
    SELECT COUNT(*)
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'payment_configuration'
        AND CONSTRAINT_NAME = 'PRIMARY'
        AND COLUMN_NAME = 'credit_count'
);
SET @payment_key_is_wrong := NOT (@payment_key_columns = 1 AND @payment_key_columns_wanted = 1);
SET @payment_changes := CONCAT_WS(
    ', ',
    IF(@payment_key_is_wrong AND @payment_key_columns > 0, 'DROP PRIMARY KEY', NULL),
    IF(@payment_has_old_key = 1, 'DROP COLUMN `payment_configuration_id`', NULL),
    IF(
        @payment_has_credit_count = 0,
        'ADD COLUMN `credit_count` INT UNSIGNED NOT NULL DEFAULT 1 CHECK (`credit_count` > 0)',
        NULL
    ),
    IF(@payment_key_is_wrong, 'ADD PRIMARY KEY (`credit_count`)', NULL)
);
SET @payment_sql := IF(
    @payment_changes = '',
    'SELECT 1',
    CONCAT('ALTER TABLE `payment_configuration` ', @payment_changes)
);
PREPARE stmt FROM @payment_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
