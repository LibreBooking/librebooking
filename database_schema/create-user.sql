-- An existing account is kept unchanged, including its credentials and its
-- rights on other databases. It only gains rights on the database below.
-- The web installer substitutes the names in this file, so keep those
-- names out of the comments.
CREATE USER IF NOT EXISTS 'lb_user'@'%' identified by 'password';

CREATE USER IF NOT EXISTS 'lb_user'@'127.0.0.1' identified by 'password';

GRANT ALL on librebooking.* to 'lb_user'@'%';
GRANT ALL on librebooking.* to 'lb_user'@'127.0.0.1';
