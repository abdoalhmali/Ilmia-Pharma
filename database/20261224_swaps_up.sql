-- Run once against the existing database before enabling the updated code.
ALTER TABLE swaps MODIFY COLUMN second_id INT NULL DEFAULT NULL;
