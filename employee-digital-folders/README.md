# Employee Digital Folders (WordPress + MySQL/MariaDB)

A WordPress plugin for storing and managing digital employee folders and documents using custom MySQL/MariaDB tables (`$wpdb`) and protected server-side file storage.

## Features

- **MySQL / MariaDB Schema (`dbDelta`)**:
  - `wp_edf_folders`: Hierarchical folders (`parent_id`), department labels, and employee ownership (`owner_user_id`).
  - `wp_edf_files`: File metadata linked to folders (`folder_id`), MIME type, size, and uploader ID.
- **Protected Server Storage**:
  - Uploaded files are saved under `wp-content/uploads/employee-digital-folders/` with `.htaccess` (`Deny from all`) and `index.php` guards.
  - Downloads are served through `admin-post.php?action=edf_download_file` after verifying login, nonce, and folder ownership/admin capability.
- **WordPress Admin UI (`Employee Folders`)**:
  - Create folders and nested subfolders, assign folders to WordPress employee accounts, upload documents, and delete files or folders recursively.
- **Employee Portal Shortcode**:
  - Add `[employee_digital_folders]` to any WordPress page so logged-in employees can browse and download files from their assigned folders.

## Installation

1. Copy the `employee-digital-folders` folder into your WordPress site's `wp-content/plugins/` directory.
2. In WordPress Admin, go to **Plugins → Installed Plugins** and activate **Employee Digital Folders**.
3. On activation, the plugin automatically creates the `edf_folders` and `edf_files` tables in your WordPress MySQL/MariaDB database and initializes the protected upload directory.
4. Go to **Employee Folders** in the WordPress admin sidebar to create folders and upload files.
5. (Optional) Create a WordPress page with the `[employee_digital_folders]` shortcode for your employees.

> **Note for Nginx servers:** `.htaccess` rules are ignored by Nginx. Add a location block to deny direct HTTP access to `/wp-content/uploads/employee-digital-folders/`:
> ```nginx
> location ~* /wp-content/uploads/employee-digital-folders/ {
>     deny all;
>     return 403;
> }
> ```
