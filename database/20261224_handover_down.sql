-- Fails safely if a representative still holds more than one route.
ALTER TABLE assignments DROP INDEX current_rep, ADD UNIQUE INDEX current_rep (current_rep);
