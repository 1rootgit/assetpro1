-- Extension DIMO Maint pour AssetPro
-- Importer après user_roles_migration.sql et maintenance_workflow.sql.
-- À importer une seule fois sur une base sauvegardée.

CREATE TABLE IF NOT EXISTS organes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  equipment_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  code VARCHAR(40) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_organe_equipment (equipment_id),
  CONSTRAINT fk_organe_equipment FOREIGN KEY (equipment_id) REFERENCES equipment(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE work_orders
  ADD COLUMN bt_type VARCHAR(20) NOT NULL DEFAULT 'Corrective' AFTER technician_id,
  ADD COLUMN planned_hours DECIMAL(7,2) NULL AFTER bt_type,
  ADD COLUMN downtime_hours DECIMAL(7,2) NULL AFTER planned_hours,
  ADD COLUMN supplier VARCHAR(120) NULL AFTER downtime_hours,
  ADD COLUMN main_technician_id INT UNSIGNED NULL AFTER supplier,
  ADD COLUMN cost DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER main_technician_id,
  ADD CONSTRAINT fk_bt_main_tech FOREIGN KEY (main_technician_id) REFERENCES users(id) ON DELETE SET NULL,
  ADD INDEX idx_bt_type (bt_type),
  ADD INDEX idx_bt_main_tech (main_technician_id);

ALTER TABLE intervention_requests
  ADD COLUMN emitter_id INT UNSIGNED NULL AFTER requester_id,
  ADD COLUMN recipient_id INT UNSIGNED NULL AFTER emitter_id,
  ADD COLUMN symptom_code VARCHAR(40) NULL AFTER priority,
  ADD COLUMN rubrique VARCHAR(80) NULL AFTER symptom_code,
  ADD COLUMN organe_id INT UNSIGNED NULL AFTER rubrique,
  ADD COLUMN equipment_state VARCHAR(40) NULL AFTER organe_id,
  ADD COLUMN observation TEXT NULL AFTER equipment_state,
  ADD COLUMN request_comment TEXT NULL AFTER observation,
  ADD COLUMN incident_start DATETIME NULL AFTER request_comment,
  ADD COLUMN desired_start DATETIME NULL AFTER incident_start,
  ADD COLUMN desired_end DATETIME NULL AFTER desired_start,
  ADD COLUMN bt_id INT UNSIGNED NULL AFTER desired_end,
  ADD CONSTRAINT fk_di_emitter FOREIGN KEY (emitter_id) REFERENCES users(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_di_recipient FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_di_organe FOREIGN KEY (organe_id) REFERENCES organes(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_di_bt FOREIGN KEY (bt_id) REFERENCES work_orders(id) ON DELETE SET NULL,
  ADD INDEX idx_di_bt (bt_id),
  ADD INDEX idx_di_emitter (emitter_id),
  ADD INDEX idx_di_recipient (recipient_id);

ALTER TABLE maintenance
  ADD COLUMN bt_id INT UNSIGNED NULL AFTER id,
  ADD COLUMN linked_bt TINYINT(1) NOT NULL DEFAULT 0 AFTER bt_id,
  ADD CONSTRAINT fk_maint_bt FOREIGN KEY (bt_id) REFERENCES work_orders(id) ON DELETE SET NULL,
  ADD INDEX idx_maint_bt (bt_id);

CREATE TABLE IF NOT EXISTS intervention_steps (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  request_id INT UNSIGNED NOT NULL,
  step_status VARCHAR(40) NOT NULL,
  step_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  author_id INT UNSIGNED NULL,
  note TEXT NULL,
  INDEX idx_step_request (request_id, step_date),
  CONSTRAINT fk_step_request FOREIGN KEY (request_id) REFERENCES intervention_requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_step_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bt_activities (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  bt_id INT UNSIGNED NOT NULL,
  technician_id INT UNSIGNED NOT NULL,
  organe_id INT UNSIGNED NULL,
  start_dt DATETIME NULL,
  end_dt DATETIME NULL,
  computed_hours DECIMAL(7,2) NULL,
  symptom_code VARCHAR(40) NULL,
  comment TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_activity_bt (bt_id),
  INDEX idx_activity_tech (technician_id),
  CONSTRAINT fk_activity_bt FOREIGN KEY (bt_id) REFERENCES work_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_activity_tech FOREIGN KEY (technician_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_activity_organe FOREIGN KEY (organe_id) REFERENCES organes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

UPDATE intervention_requests d
JOIN work_orders b ON b.request_id=d.id
SET d.bt_id=b.id
WHERE d.bt_id IS NULL;

UPDATE intervention_requests
SET status='Convertie en BT'
WHERE status='Planifiée' AND bt_id IS NOT NULL;

UPDATE intervention_requests
SET status='Engagée'
WHERE status='En cours' AND bt_id IS NOT NULL;

UPDATE intervention_requests
SET emitter_id=requester_id
WHERE emitter_id IS NULL;

UPDATE work_orders
SET main_technician_id=technician_id
WHERE main_technician_id IS NULL;

UPDATE maintenance m
JOIN work_orders b ON b.maintenance_id=m.id
SET m.bt_id=b.id, m.linked_bt=1;

INSERT INTO intervention_steps(request_id,step_status,step_date,author_id,note)
SELECT d.id,d.status,d.created_at,d.requester_id,'Historique initial importé'
FROM intervention_requests d
WHERE NOT EXISTS (SELECT 1 FROM intervention_steps s WHERE s.request_id=d.id);
