CREATE TABLE customer_removals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL, requested_by INT NOT NULL, reviewer INT,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    active_customer INT GENERATED ALWAYS AS (IF(status='rejected',NULL,customer_id)) STORED UNIQUE,
    reason VARCHAR(255),created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,reviewed_at DATETIME,
    FOREIGN KEY(customer_id) REFERENCES customers(id),
    FOREIGN KEY(requested_by) REFERENCES users(id),
    FOREIGN KEY(reviewer) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE VIEW active_clients AS SELECT c.*,d.id removal_id FROM clients c
    LEFT JOIN customer_removals d ON d.active_customer=c.id
    WHERE d.id IS NULL OR d.status='pending';
CREATE TABLE order_reviews (
    order_id INT PRIMARY KEY, supervisor_id INT NOT NULL, started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(order_id) REFERENCES orders(id), FOREIGN KEY(supervisor_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE withdrawals (
    order_id INT PRIMARY KEY, rep_id INT NOT NULL, removed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(order_id) REFERENCES orders(id), FOREIGN KEY(rep_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE swap_consents (
    swap_id INT PRIMARY KEY, proposer INT NOT NULL, initiated TINYINT NOT NULL,
    invited_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, first_yes DATETIME, second_yes DATETIME, declined_by INT,
    FOREIGN KEY(swap_id) REFERENCES swaps(id), FOREIGN KEY(proposer) REFERENCES users(id),
    FOREIGN KEY(declined_by) REFERENCES users(id)
) ENGINE=InnoDB;
