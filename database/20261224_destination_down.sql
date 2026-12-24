SET @undo_destination = IF(
    EXISTS(SELECT 1 FROM swaps WHERE requested_route_id IS NOT NULL),
    'SELECT ''Rollback blocked: preserve recorded destinations'' AS warning',
    'ALTER TABLE swaps DROP FOREIGN KEY swaps_requested_route_fk, DROP COLUMN requested_route_id'
);
PREPARE undo_destination FROM @undo_destination;
EXECUTE undo_destination;
DEALLOCATE PREPARE undo_destination;
