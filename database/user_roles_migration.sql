-- AssetPro user role migration
-- Run once against the existing AssetPro database after backing it up.
-- Legacy blank roles are recovered from service assignment before changing
-- the ENUM. Service-less legacy accounts become admin_it. Accounts tied to a
-- service become chef_service.

UPDATE users
SET role = CASE WHEN service_id IS NULL THEN 'admin' ELSE 'manager' END
WHERE role = '';

ALTER TABLE users
  MODIFY role ENUM('admin','manager','admin_it','chef_maintenance','chef_service')
  NOT NULL DEFAULT 'chef_service';

UPDATE users
SET role = CASE role
  WHEN 'admin' THEN 'admin_it'
  WHEN 'manager' THEN 'chef_service'
  ELSE role
END;

ALTER TABLE users
  MODIFY role ENUM('admin_it','chef_maintenance','chef_service')
  NOT NULL DEFAULT 'chef_service';
