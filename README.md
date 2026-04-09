# Agriculture Systems - Seeds & Fertilizer Distribution

This is a web-based system designed to manage the distribution of seeds and fertilizers to farmers based on their land quantity.

## Features

- **Farmer Dashboard**: View institutional land records and request seeds or fertilizers.
- **Officer Dashboard**: Search land by UPI and assign it to farmers, manage requests.
- **Distributor Dashboard**: Fulfill approved resource requests.

## Access Points

- **Farmer/Officer/Distributor**: All users should access the system via `dashboard.php` after logging in.
- **Direct access** to dashboard sub-files in the `dashboards/` directory is prohibited for security reasons and will result in a redirect.

## UPI Example
- Sample UPI for searching: `4/04/10/05/1234`
- **Role-Based Access**: Secure login and registration for each user type.
- **Automatic Calculation**: Seeds and fertilizers are allocated based on land area (e.g., 50kg seeds/Ha, 100kg fertilizer/Ha).

## Technology Stack

- **Backend**: PHP 7.4+
- **Database**: MySQL/MariaDB
- **Frontend**: Tailwind CSS (CDN)
- **Icons**: Heroicons

## Setup Instructions

1.  **Database Setup**:
    - Open your MySQL management tool (like phpMyAdmin).
    - Create a new database named `agriculture_system`.
    - Import the `schema.sql` file provided in the root directory.

2.  **Configuration**:
    - Open `db.php` and update the database credentials (host, dbname, user, password) if they differ from the defaults (localhost, root, no password).

3.  **Run**:
    - Place the project folder in your web server's root directory (e.g., `C:\xampp\htdocs\Agriculture_Systems`).
    - Open your browser and navigate to `http://localhost/Agriculture_Systems`.

## Default Allocation Settings
- **Seeds**: 50.00 Kg per Hectare
- **Fertilizer**: 100.00 Kg per Hectare
*(These can be adjusted in the `settings` table in the database)*
