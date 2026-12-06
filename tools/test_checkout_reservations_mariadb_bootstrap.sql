-- SYNTHETIC ONLY. Run once via mariadbd --bootstrap --skip-networking on a
-- newly initialized disposable data directory, never via a shared server or
-- production. This script creates an isolated database, not an app migration.
-- Verified on MariaDB 11.8.9. Exit zero covers only single-session SQL constraints;
-- it does not exercise PDO behavior, locking or races between concurrent clients.
-- Bootstrap emits an error/nonzero exit if an assertion violates its CHECK.
-- Receipt uniqueness below is observational: application settlement additionally
-- requires the existing global receipt digest claim alongside order fulfillment
-- in its own transaction. Do not use this table to authorize fulfillment.
CREATE DATABASE c360_checkout_test;
USE c360_checkout_test;
CREATE TABLE care360_checkout_reservations (
 order_reference VARBINARY(43) NOT NULL PRIMARY KEY,
 attempt_reference VARBINARY(46) NOT NULL UNIQUE,
 owner_id BIGINT UNSIGNED NOT NULL CHECK (owner_id > 0),
 processor VARBINARY(32) NOT NULL,
 amount_minor BIGINT UNSIGNED NOT NULL CHECK (amount_minor > 0),
 currency BINARY(3) NOT NULL,
 receipt_reference VARBINARY(128) NULL,
 UNIQUE (processor, receipt_reference)
) ENGINE=InnoDB;
CREATE TABLE assertions (check_name VARCHAR(64), passed INT CHECK (passed=1)) ENGINE=InnoDB;
INSERT INTO care360_checkout_reservations VALUES ('o1','a1',1,'paystack',1,'NGN',NULL),('o2','a2',1,'paystack',1,'NGN',NULL),('o3','a3',1,'paystack',1,'NGN',NULL),('o4','a4',1,'other',1,'NGN',NULL);
INSERT IGNORE INTO care360_checkout_reservations VALUES ('o1','a5',1,'paystack',1,'NGN',NULL),('o5','a1',1,'paystack',1,'NGN',NULL),('o6','a6',0,'paystack',1,'NGN',NULL),('o7','a7',1,'paystack',0,'NGN',NULL);
INSERT INTO assertions SELECT 'unique order and attempt, positive values',COUNT(*)=4 FROM care360_checkout_reservations;
UPDATE care360_checkout_reservations SET receipt_reference='Ab' WHERE order_reference='o1';
UPDATE IGNORE care360_checkout_reservations SET receipt_reference='Ab' WHERE order_reference='o2';
INSERT INTO assertions SELECT 'duplicate receipt rejected',receipt_reference IS NULL FROM care360_checkout_reservations WHERE order_reference='o2';
UPDATE care360_checkout_reservations SET receipt_reference='ab' WHERE order_reference='o2';
UPDATE care360_checkout_reservations SET receipt_reference='Ab ' WHERE order_reference='o3';
UPDATE care360_checkout_reservations SET receipt_reference='Ab' WHERE order_reference='o4';
INSERT INTO assertions SELECT 'case and bytes preserved',COUNT(*)=2 FROM care360_checkout_reservations WHERE receipt_reference='Ab';
INSERT INTO assertions SELECT 'default autocommit',@@session.autocommit=1;
SET SESSION autocommit=0;
INSERT INTO assertions SELECT 'disabled autocommit',@@session.autocommit=0;
COMMIT;
SET SESSION autocommit=1;
INSERT INTO assertions SELECT 'require all five recorded assertions', COUNT(*)=5 FROM assertions;
