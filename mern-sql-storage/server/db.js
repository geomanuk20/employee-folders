import mysql from 'mysql2/promise';

export const pool = mysql.createPool({
  host: process.env.DB_HOST || '127.0.0.1',
  port: Number(process.env.DB_PORT || 3306),
  user: process.env.DB_USER || 'wpuser',
  password: process.env.DB_PASSWORD || 'wppass',
  database: process.env.DB_NAME || 'employee_sql_storage',
  waitForConnections: true,
  connectionLimit: 10,
});

/**
 * Initialize SQL tables for hierarchical folders and binary file storage (LONGBLOB).
 */
export async function initSchema() {
  await pool.query(`
    CREATE TABLE IF NOT EXISTS folders (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      name VARCHAR(191) NOT NULL,
      parent_id BIGINT UNSIGNED NULL DEFAULT NULL,
      department VARCHAR(120) NOT NULL DEFAULT '',
      employee_name VARCHAR(191) NOT NULL DEFAULT '',
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      KEY idx_parent (parent_id),
      CONSTRAINT fk_folder_parent
        FOREIGN KEY (parent_id) REFERENCES folders(id)
        ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
  `);

  await pool.query(`
    CREATE TABLE IF NOT EXISTS files (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      folder_id BIGINT UNSIGNED NOT NULL,
      title VARCHAR(255) NOT NULL,
      file_name VARCHAR(255) NOT NULL,
      mime_type VARCHAR(120) NOT NULL DEFAULT 'application/octet-stream',
      file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
      file_data LONGBLOB NOT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      KEY idx_folder (folder_id),
      CONSTRAINT fk_file_folder
        FOREIGN KEY (folder_id) REFERENCES folders(id)
        ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
  `);
}
