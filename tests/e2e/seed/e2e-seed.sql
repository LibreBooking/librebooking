-- Test data for the Playwright stack: a standalone copy of the demo data.
-- setup-test-database.sh loads it through LB_TEST_SAMPLE_DATA instead of
-- sample-data-utf8.sql.
--
-- Logins: admin and user (password).

SET foreign_key_checks = 0;

insert into `groups` (`group_id`, `name`) values (1, 'Group Administrators'), (2, 'Application Administrators'), (3, 'Resource Administrators'), (4, 'Schedule Administrators'),
  -- Only the user is a member (attribute-scope.spec.ts).
  (5, 'E2E Group');

insert into `group_roles` values (1, 1);
insert into `group_roles` values (2, 2);
insert into `group_roles` values (4, 4);

insert into `users` (`fname`, `lname`, `email`, `username`, `password`, `salt`, `timezone`, `lastlogin`, `status_id`, `date_created`, `language`, `organization`)
values ('User', 'User', 'user@example.com', 'user', '7b6aec38ff9b7650d64d0374194307bdde711425', '3b3dbb9b', 'America/New_York', '2008-09-16 01:59:00', 1, now(), 'en_us', 'XYZ Org Inc.'),
       ('Admin', 'Admin', 'admin@example.com', 'admin', '70f3e748c6801656e4aae9dca6ee98ab137d952c', '4a04db87', 'America/New_York', '2010-03-26 12:44:00', 1, now(), 'en_us', 'ABC Org Inc.');

insert into `user_groups` (`user_id`, `group_id`) values (2, 2), (1, 5);

-- A second schedule with its own resource (attribute-scope.spec.ts). Schedule 1 comes from create-data.sql.
insert into `schedules` (`schedule_id`, `name`, `isdefault`, `weekdaystart`, `layout_id`) values (2, 'Second Schedule', 0, 0, 1);

insert into `resources` (`resource_id`, `name`, `location`, `contact_info`, `description`, `notes`, `min_duration`, `min_increment`, `max_duration`, `unit_cost`, `autoassign`, `requires_approval`, `allow_multiday_reservations`, `max_participants`, `min_notice_time_add`, `max_notice_time`, `image_name`, `legacyid`, `schedule_id`) VALUES
  (1, 'Conference Room 1', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 1, 0, 1, NULL, NULL, NULL, 'resource1.jpg', NULL, 1),
  (2, 'Conference Room 2', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 1, 0, 1, NULL, NULL, NULL, 'resource2.jpg', NULL, 1),
  -- Markup in names (resource-group-names.spec.ts): stored entity-encoded, as the admin pages store names.
  (3, 'Lab &lt;img src=x onerror=window.e2eInjected=1&gt;', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 1, 0, 1, NULL, NULL, NULL, NULL, NULL, 1),
  (4, 'Second Room', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 1, 0, 1, NULL, NULL, NULL, NULL, NULL, 2);

-- Stored raw, as the API stores names.
insert into `resource_groups` (`resource_group_id`, `resource_group_name`, `parent_id`) values
  (1, 'Group <img src=x onerror=window.e2eInjected=1>', NULL);

insert into `resource_group_assignment` (`resource_group_id`, `resource_id`) values (1, 1), (1, 3);

insert into `accessories` (`accessory_id`, `accessory_name`, `accessory_quantity`) values
  (1, 'accessory limited to 10', 10),
  (2, 'accessory limited to 2', 2),
  (3, 'unlimited accessory', NULL);

insert into `user_resource_permissions` values (1,1,1,0),(1,2,1,0),(1,3,1,0),(2,1,1,0),(2,2,1,0),(2,3,1,0),(1,4,1,0),(2,4,1,0);

insert into `custom_attributes` (`custom_attribute_id`,`display_label`,`display_type`,`attribute_category`,`validation_regex`,`is_required`,`possible_values`) VALUES
  (1, 'Test Number', 1, 1, null, false, null),
  (2, 'Test String', 1, 1, null, false, null),
  (3, 'Test Number', 1, 4, null, false, null),
  (4, 'Test String', 1, 4, null, false, null),
  -- Limited to Conference Room 2 (attribute-edit-keeps-limit.spec.ts).
  (5, 'Limited Text', 1, 4, null, false, null),
  (6, 'Limited Reservation Text', 1, 1, null, false, null);

-- Both are limited to Conference Room 2.
insert into `custom_attribute_scope` (`custom_attribute_id`, `dimension`, `entity_id`) values (5, 'resource', 2), (6, 'resource', 2);

-- A reservation for tomorrow, inside the default date filter of the manage
-- reservations page (bulk-selection.spec.ts). Owned by user 1 on resource 1.
insert into `reservation_series` (`series_id`, `date_created`, `title`, `allow_participation`, `allow_anon_participation`, `type_id`, `status_id`, `repeat_type`, `owner_id`)
values (1, now(), 'E2E reservation', 0, 0, 1, 1, 'none', 1);

insert into `reservation_instances` (`reservation_instance_id`, `start_date`, `end_date`, `reference_number`, `series_id`)
values (1, curdate() + interval 1 day + interval 14 hour, curdate() + interval 1 day + interval 15 hour, 'e2e-reservation-1', 1);

insert into `reservation_resources` (`series_id`, `resource_id`, `resource_level_id`) values (1, 1, 1);

insert into `reservation_users` (`reservation_instance_id`, `user_id`, `reservation_user_level`) values (1, 1, 1);

SET foreign_key_checks = 1;
