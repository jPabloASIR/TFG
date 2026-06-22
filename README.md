# NexTrack v2.0

Incident and project management system (bugtracker) built as a final degree project for the Network Systems Administration (ASIR) program.

NexTrack handles the registration, assignment, prioritization, and resolution of software issues across a team, with real-time communication, asset tracking, and an audit log panel.

## Table of contents

- [Features](#features)
- [Technology stack](#technology-stack)
- [Requirements](#requirements)
- [Installation](#installation)
  - [Local environment (XAMPP)](#local-environment-xampp)
  - [Production environment (dedicated VMs)](#production-environment-dedicated-vms)
- [Configuration](#configuration)
- [Project structure](#project-structure)
- [Roles and permissions](#roles-and-permissions)
- [Main modules](#main-modules)
- [Security](#security)
- [Maintenance](#maintenance)
- [License](#license)

## Features

- Full issue lifecycle (open, in progress, in review, resolved, closed)
- Projects and sprints with a kanban view
- Configurable SLA per project with expiration alerts
- Built-in communication tools: activity feed, forum with Markdown support, and direct messaging with polling
- Hardware and software asset inventory
- Real-time audit log panel
- Data-driven analysis assistant with no external API dependency
- Role-based access control with seven permission levels

## Technology stack

| Component       | Technology                | Version       |
|------------------|----------------------------|----------------|
| Backend          | PHP                        | 8.1+           |
| Database         | MySQL / MariaDB            | 8.0+ / 10.11   |
| Web server       | Apache                      | 2.4+           |
| Frontend         | HTML5, CSS3, vanilla JS     | ES2022         |
| Charts           | Chart.js                    | 4.x            |
| Calendar         | FullCalendar                 | 6.x            |
| PDF generation   | ReportLab (Python)           | 4.x            |

## Requirements

- PHP 8.1 or higher, with the following modules enabled: PDO, pdo_mysql, mbstring, json, session
- MySQL or MariaDB 8.0 or higher
- Apache 2.4 or higher with mod_rewrite and mod_headers enabled
- A current version of Chrome, Firefox, or Edge

## Installation

### Local environment (XAMPP)

Clone the repository into the server directory:

```bash
git clone https://github.com/<username>/nextrack.git C:\xampp\htdocs\nextrack
```

Start Apache and MySQL from the XAMPP control panel.

Open the installer in a browser:

```
http://localhost/nextrack/setup.php
```

Complete the setup form with the following values:

| Field      | Value                     |
|------------|----------------------------|
| Database   | nextrack                   |
| Username   | root                       |
| Password   | leave empty for local XAMPP |

The installer creates all required tables and a default administrator account.

Remove setup.php from the server once the installation is complete. This step is not optional; leaving the file in place allows anyone to re-run the installer and overwrite the existing configuration.

If the SLA module is required, run the corresponding migration through phpMyAdmin:

```
database/sla_migration.sql
```

The application is then available at:

```
http://localhost/nextrack/
```

#### Default credentials

| Username | Password | Role                    |
|----------|----------|---------------------------|
| admin    | admin123 | SuperAdmin (level 100)     |
| demo     | demo123  | Developer (level 40)       |

These credentials should be changed before the application is used outside a local test environment.

### Production environment (dedicated VMs)

NexTrack is designed to run on a two-tier architecture that separates the web server from the database server. The following example describes a deployment on Proxmox VE using two Debian 12 virtual machines.

```
VM1 - Web server                          VM2 - Database server
Apache + PHP 8.2          TCP/3306        MariaDB 10.11
UFW: ports 80, 22        ----------->     UFW: inbound only from VM1
```

On the web server (VM1):

```bash
apt-get install apache2 php php-mysql php-mbstring php-json php-curl php-gd
a2enmod rewrite headers
systemctl restart apache2
```

The VirtualHost configuration must set ServerName to the actual server IP or domain rather than localhost; otherwise AJAX requests will be sent to an incorrect address.

On the database server (VM2):

```bash
apt-get install mariadb-server
mysql_secure_installation
```

Restrict database access to the web server only:

```bash
ufw allow from <VM1_IP> to any port 3306
ufw enable
```

Transfer the project and set ownership:

```bash
scp -r nextrack/ user@<VM1_IP>:/var/www/
ssh user@<VM1_IP> "chown -R www-data:www-data /var/www/nextrack"
```

Run setup.php as described above and remove it once installation finishes.

## Configuration

The main configuration file is located at config/app.php.

| Setting             | Description |
|----------------------|-------------|
| Database connection  | Host, database name, username, and password |
| base_url($path)      | Builds absolute URLs and detects deployment subfolders automatically |
| Session handling     | Cookie settings and session regeneration after login |

When deploying to a domain or IP address other than localhost, the output of base_url() should be verified, since an incorrect value will cause AJAX requests to target the wrong path.

## Project structure

```
nextrack/
├── config/app.php          Central configuration: database, session, helpers
├── includes/
│   ├── header.php          Header markup and navigation
│   └── footer.php          Scripts and the api() AJAX helper
├── incidencias/             Issue tracking module
├── proyectos/                Project CRUD
├── sprints/                  Sprint planning
├── coms/                     Feed, forum, and messaging
├── gestion_activos.php       Asset inventory
├── log.php                   Audit log panel
├── pages.php                 Documentation center
├── index.php                 Main dashboard
├── database/                  SQL scripts and migrations
└── docs/                      Generated documentation PDFs
```

## Roles and permissions

Access control is based on numeric levels. The function tiene_nivel($n) checks whether the current user meets the minimum required level for a given action.

| Role       | Level | Permissions |
|------------|-------|-------------|
| SuperAdmin | 100   | Full access, including user management and role assignment |
| Admin      | 80    | Project and user management, access to the audit log |
| Lead       | 60    | Create projects, manage sprints, assign issues |
| Developer  | 40    | Create and edit issues, assets, and forum threads |
| Tester     | 30    | Create issues, mark as resolved, comment |
| Reporter   | 20    | Create issues and comment |
| Viewer     | 10    | Read-only access |

## Main modules

| Module               | Description |
|-----------------------|-------------|
| Dashboard             | Global KPIs, assigned issues, recent activity, active sprints |
| Issue tracking         | Filterable listings, change history, Markdown comments, SLA tracking |
| Projects and sprints   | Project CRUD, kanban view, per-project roles |
| Communications          | Activity feed, categorized forum with voting, polling-based messaging |
| Asset management        | Hardware and software inventory, warranty alerts, CSV export |
| Activity log             | Real-time auditing with filters by severity, type, and IP address |
| Analysis assistant       | Unassigned issue detection, weekly summaries, duplicate detection |

## Security

- Database queries use PDO with prepared statements, which eliminates SQL injection as a viable attack vector
- A CSRF token is generated per session and validated on every POST request
- All output is escaped with htmlspecialchars() before rendering
- HTTP security headers are set, including X-Frame-Options, X-Content-Type-Options, and Content-Security-Policy
- The database is not reachable from outside the authorized web server
- setup.php must be removed after installation

## Maintenance

| Task                     | Frequency  | Action |
|---------------------------|------------|--------|
| Full backup                | Weekly     | SQL export via phpMyAdmin or mysqldump |
| Audit log cleanup           | Monthly    | DELETE FROM audit_log WHERE created_at < DATE_SUB(NOW(), INTERVAL 6 MONTH) |
| Table optimization          | Monthly    | OPTIMIZE TABLE incidencias, audit_log, mensajes |
| Index review                  | Quarterly  | SHOW INDEX FROM table_name |

## License

This project was developed for academic purposes as a final degree project for the ASIR program at IES La Marisma, 2025-2026 academic year.

