-- Familles d’équipements pour AssetPro.
-- Importer une seule fois après les migrations de rôles et DIMO Maint.

CREATE TABLE IF NOT EXISTS equipment_families (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_equipment_family_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO equipment_families(name) VALUES ('À classer')
ON DUPLICATE KEY UPDATE name=VALUES(name);

ALTER TABLE equipment
  ADD COLUMN family_id INT UNSIGNED NULL AFTER category_id,
  ADD INDEX idx_equipment_family (family_id),
  ADD CONSTRAINT fk_equipment_family FOREIGN KEY (family_id)
    REFERENCES equipment_families(id) ON DELETE RESTRICT;

UPDATE equipment
SET family_id=(SELECT id FROM equipment_families WHERE name='À classer' LIMIT 1)
WHERE family_id IS NULL;

ALTER TABLE equipment MODIFY family_id INT UNSIGNED NOT NULL;
