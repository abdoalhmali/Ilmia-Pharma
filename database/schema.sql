CREATE DATABASE IF NOT EXISTS ilmia CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ilmia;
SET NAMES utf8mb4;
SET default_storage_engine=InnoDB;
CREATE TABLE users(
 id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(50) UNIQUE NOT NULL, name VARCHAR(120) NOT NULL,
 password_hash VARCHAR(255) NOT NULL, role ENUM('sup','rep') NOT NULL,
 supervisor_id INT, FOREIGN KEY(supervisor_id) REFERENCES users(id),
 active BOOLEAN DEFAULT TRUE, version INT DEFAULT 1,
 created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CHECK((role='rep')=(supervisor_id IS NOT NULL))
);
CREATE TABLE routes(
 id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(120) UNIQUE NOT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE assignments(
 id INT AUTO_INCREMENT PRIMARY KEY,route_id INT NOT NULL,rep_id INT NOT NULL,
 started DATETIME DEFAULT CURRENT_TIMESTAMP,ended DATETIME,
 current_route INT GENERATED ALWAYS AS (IF(ended IS NULL,route_id,NULL)) STORED UNIQUE,
 current_rep INT GENERATED ALWAYS AS (IF(ended IS NULL,rep_id,NULL)) STORED UNIQUE,
 FOREIGN KEY(route_id) REFERENCES routes(id), FOREIGN KEY(rep_id) REFERENCES users(id)
);
CREATE TABLE customers(
 id INT AUTO_INCREMENT PRIMARY KEY,code VARCHAR(40) UNIQUE NOT NULL,name VARCHAR(120) NOT NULL,category VARCHAR(120) NOT NULL,
 area VARCHAR(120) NOT NULL,street VARCHAR(120) NOT NULL,phone VARCHAR(24) NOT NULL,
 route_id INT NOT NULL,FOREIGN KEY(route_id) REFERENCES routes(id),
 created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
CREATE TABLE products(
 id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) UNIQUE NOT NULL,name VARCHAR(120) NOT NULL, price BIGINT NOT NULL CHECK(price>0),
 created_at DATETIME DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
CREATE TABLE orders(
 id INT AUTO_INCREMENT PRIMARY KEY,customer_id INT NOT NULL,rep_id INT NOT NULL,
 status ENUM('pending','approved','rejected','cancelled') DEFAULT 'pending',
 total BIGINT NOT NULL CHECK(total>0), reason VARCHAR(255),version INT DEFAULT 1,
 created_at DATETIME DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 reviewer INT,reviewed_at DATETIME, FOREIGN KEY(reviewer) REFERENCES users(id),
 FOREIGN KEY(customer_id) REFERENCES customers(id),FOREIGN KEY(rep_id) REFERENCES users(id),
 INDEX(status,created_at)
);
CREATE TABLE items(
 order_id INT,product_id INT,price BIGINT NOT NULL CHECK(price>0),qty INT NOT NULL CHECK(qty>0),
 PRIMARY KEY(order_id,product_id), FOREIGN KEY(order_id) REFERENCES orders(id),FOREIGN KEY(product_id) REFERENCES products(id)
);
CREATE TABLE collections(
 id INT AUTO_INCREMENT PRIMARY KEY,order_id INT NOT NULL,rep_id INT NOT NULL,
 amount BIGINT NOT NULL CHECK(amount>0),status ENUM('pending','approved','rejected') DEFAULT 'pending',
 reason VARCHAR(255),created_at DATETIME DEFAULT CURRENT_TIMESTAMP, reviewer INT,reviewed_at DATETIME,
 FOREIGN KEY(reviewer) REFERENCES users(id),FOREIGN KEY(order_id) REFERENCES orders(id),FOREIGN KEY(rep_id) REFERENCES users(id),
 INDEX(status,created_at)
);
CREATE TABLE ledger(
 id INT AUTO_INCREMENT PRIMARY KEY,order_id INT NOT NULL, collection_id INT UNIQUE,
 kind ENUM('sale','payment','cancel') NOT NULL,amount BIGINT NOT NULL,
 created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
 marker INT GENERATED ALWAYS AS (IF(kind='payment',NULL,order_id)) STORED, UNIQUE(marker,kind),
 FOREIGN KEY(order_id) REFERENCES orders(id),FOREIGN KEY(collection_id) REFERENCES collections(id),
 CHECK((kind='payment')=(collection_id IS NOT NULL)),CHECK(IF(kind='sale',amount>0,amount<0))
);
CREATE TABLE customer_balances(
 customer_id INT PRIMARY KEY, balance BIGINT NOT NULL CHECK(balance>=0),
 FOREIGN KEY(customer_id) REFERENCES customers(id)
) ENGINE=InnoDB;
INSERT INTO customer_balances(customer_id,balance)
 SELECT o.customer_id,SUM(l.amount) FROM ledger l JOIN orders o ON o.id=l.order_id GROUP BY o.customer_id;
CREATE TRIGGER ledger_projection AFTER INSERT ON ledger FOR EACH ROW
 INSERT INTO customer_balances(customer_id,balance)
 VALUES ((SELECT customer_id FROM orders WHERE id=NEW.order_id),GREATEST(NEW.amount,0))
 ON DUPLICATE KEY UPDATE balance=balance+NEW.amount;
CREATE TABLE swaps(
 id INT AUTO_INCREMENT PRIMARY KEY,first_id INT NOT NULL,second_id INT NOT NULL,
 FOREIGN KEY(first_id) REFERENCES assignments(id), FOREIGN KEY(second_id) REFERENCES assignments(id),
 status ENUM('pending','approved','deferred','rejected') DEFAULT 'pending',reason VARCHAR(255),
 created_at DATETIME DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
CREATE TABLE audit(
 id INT AUTO_INCREMENT PRIMARY KEY,actor INT,action VARCHAR(60) NOT NULL,target INT,details TEXT,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(actor) REFERENCES users(id)
);
CREATE TABLE notifications(
 id INT AUTO_INCREMENT PRIMARY KEY,user_id INT NOT NULL,body VARCHAR(500) NOT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id)
);
CREATE VIEW clients AS SELECT c.*,a.rep_id AS owner,u.supervisor_id AS team,r.name AS route,u.name AS agent
 FROM customers c JOIN assignments a ON a.current_route=c.route_id JOIN routes r ON r.id=c.route_id JOIN users u ON u.id=a.rep_id;
CREATE VIEW sales AS SELECT o.*,c.owner,c.team,c.name AS customer,c.route,c.agent,u.name AS author,
 COALESCE((SELECT SUM(l.amount) FROM ledger l WHERE l.order_id=o.id),0) AS balance,
 DATEDIFF(CURDATE(),o.created_at) AS age,
 EXISTS(SELECT 1 FROM collections k WHERE k.order_id=o.id AND k.status!='rejected') AS locked
 FROM orders o JOIN clients c ON c.id=o.customer_id JOIN users u ON u.id=o.rep_id;
CREATE VIEW receipts AS SELECT k.*,s.customer,s.customer_id,s.owner,s.team,s.balance,u.name AS author
 FROM collections k JOIN sales s ON s.id=k.order_id JOIN users u ON u.id=k.rep_id;
