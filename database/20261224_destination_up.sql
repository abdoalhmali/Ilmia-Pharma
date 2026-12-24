ALTER TABLE swaps
    ADD COLUMN requested_route_id INT NULL,
    ADD CONSTRAINT swaps_requested_route_fk FOREIGN KEY (requested_route_id) REFERENCES routes(id);
