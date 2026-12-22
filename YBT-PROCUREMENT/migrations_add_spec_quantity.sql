USE ybt_procurement;
ALTER TABLE product_specifications ADD COLUMN quantity INT NOT NULL DEFAULT 1;
UPDATE product_specifications SET quantity = 1 WHERE quantity IS NULL;