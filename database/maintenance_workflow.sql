-- AssetPro : demandes d’intervention et bons de travail
-- À importer dans la base AssetPro existante.
CREATE TABLE IF NOT EXISTS intervention_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  equipment_id INT UNSIGNED NOT NULL,
  service_id INT UNSIGNED NOT NULL,
  requester_id INT UNSIGNED NOT NULL,
  description TEXT NOT NULL,
  priority VARCHAR(20) NOT NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'Soumise',
  decision_note TEXT NULL,
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_di_service (service_id, status),
  INDEX idx_di_equipment (equipment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS work_orders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  request_id INT UNSIGNED NOT NULL,
  technician_id INT UNSIGNED NOT NULL,
  scheduled_at DATETIME NOT NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'Planifié',
  report TEXT NULL,
  maintenance_id INT UNSIGNED NULL,
  completed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bt_request (request_id),
  INDEX idx_bt_tech (technician_id, status),
  CONSTRAINT fk_bt_request FOREIGN KEY (request_id) REFERENCES intervention_requests(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS workflow_notifications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  request_id INT UNSIGNED NOT NULL,
  title VARCHAR(250) NOT NULL,
  message VARCHAR(590) NOT NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_workflow_recipient (user_id, read_at, created_at),
  CONSTRAINT fk_notification_request FOREIGN KEY (request_id) REFERENCES intervention_requests(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

