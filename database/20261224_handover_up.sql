-- Allow multiple routes per representative. Keep current_route unique.
ALTER TABLE assignments DROP INDEX current_rep, ADD INDEX current_rep (current_rep);
