# Ken's Marketing Decision Support System

A web-based Decision Support System (DSS) for Ken's Marketing, a retail business in Polangui, Albay. This project was developed as a BS Information Systems capstone project at Bicol University Polangui.

The application brings sales, inventory, and decision support workflows into one system, helping store personnel record transactions, monitor stock, and use sales history to support day-to-day decisions.

## Core Modules

- **Role-Based Access Control (RBAC):** Role-aware access to system functions for administrators and store personnel.
- **POS Sales Recording:** Record sales transactions and maintain an operational sales ledger.
- **Inventory and Stock Monitoring:** Manage products, track stock levels, and support restocking workflows.
- **Velocity-Based Demand Forecasting:** Use recorded sales velocity to inform product demand and replenishment decisions.
- **What-If Discount and Promo Simulator:** Explore discount and promotional scenarios to support pricing decisions.
- **Dynamic Reports:** Review business and sales information through configurable reports.
- **Audit Trail Logging:** Record relevant user and system activity for operational accountability.

## Technology Stack

- **Backend:** Laravel and PHP
- **Frontend:** Blade templates, Tailwind CSS, and Vite
- **Database:** MySQL or MariaDB

## Quality Evaluation

The system was evaluated by 30 respondents, including store personnel and external IT evaluators, using ISO/IEC 25010 software quality standards. It achieved a grand weighted mean of **4.69**.

## Local Setup

### Prerequisites

Install PHP and Composer, Node.js and npm, and a running MySQL or MariaDB server. Configure a database and user for the application before running migrations.

### Installation

1. Clone the repository and enter the project directory.

   ```sh
   git clone https://github.com/markselwyn/KENS-MARKETING.git
   cd KENS-MARKETING
   ```

2. Install PHP and JavaScript dependencies.

   ```sh
   composer install
   npm install
   ```

3. Create the local environment file and generate an application key.

   ```sh
   cp .env.example .env
   php artisan key:generate
   ```

4. Update `.env` with your local database connection settings, then run migrations and seed the database.

   ```sh
   php artisan migrate --seed
   ```

5. Start the development servers in separate terminals.

   ```sh
   php artisan serve
   npm run dev
   ```

Open the local URL reported by `php artisan serve` in your browser. Keep `.env` and other machine-specific configuration local; they are excluded from version control.
