# YBT PROCUREMENT - Invoice Management System

A professional XAMPP localhost website for YBT PROCUREMENT with comprehensive invoice management capabilities.

## Features

### Core Functionality
- **Invoice Creation**: Create detailed invoices with multiple product specifications
- **Product Management**: Add product images, multiple descriptions, and varying prices
- **Multi-Currency Support**: Automatic conversion between Chinese Yuan (¥) and Nigerian Naira (₦)
- **Fee Calculations**: 
  - Procurement fee (configurable percentage)
  - Express fee (per product)
  - Automatic totals calculation
- **Client Management**: Add, edit, and manage client information
- **PDF Export**: Professional PDF generation for invoices
- **Settings Management**: Configure exchange rates, fees, company details

### Design & Styling
- **Professional Bootstrap 5 Design**
- **Brand Colors**: Gold (#FFD700) and Green (#228B22)
- **Responsive Layout**: Works on desktop, tablet, and mobile
- **Print-Friendly**: Optimized for printing and PDF export

## Installation Instructions

### Prerequisites
- XAMPP (Apache + MySQL + PHP)
- Web browser

### Setup Steps

1. **Start XAMPP Services**
   - Open XAMPP Control Panel
   - Start Apache and MySQL services

2. **Database Setup**
   - Open phpMyAdmin (http://localhost/phpmyadmin)
   - Import the `database.sql` file to create the database structure
   - Or manually run the SQL commands from `database.sql`

3. **File Placement**
   - Copy all project files to your XAMPP htdocs directory
   - Example: `C:\xampp\htdocs\ybt-procurement\`

4. **Permissions**
   - Ensure the `uploads/` directory has write permissions
   - This directory stores product images and company logos

5. **Access the Application**
   - Open your web browser
   - Navigate to: `http://localhost/ybt-procurement/`

## File Structure

```
YBT-PROCUREMENT/
├── index.php              # Dashboard/Homepage
├── create_invoice.php      # Invoice creation form
├── view_invoice.php        # Invoice display page
├── export_pdf.php          # PDF export functionality
├── settings.php            # System settings management
├── clients.php             # Client management
├── config.php              # Database configuration
├── database.sql            # Database structure
├── uploads/                # Directory for uploaded files
└── README.md              # This file
```

## Usage Guide

### Creating Your First Invoice

1. **Configure Settings** (Recommended first step)
   - Go to Settings page
   - Set exchange rate (₦ per ¥1)
   - Set procurement fee percentage
   - Add company address
   - Upload company logo (optional)

2. **Add Clients** (Optional)
   - Go to Clients page
   - Add client information for easier invoice creation

3. **Create Invoice**
   - Click "Create New Invoice" from dashboard
   - Select client (optional)
   - Add product items:
     - Upload product image
     - Set quantity
     - Add express fee per product
     - Add multiple specifications (description + price)
   - Review calculated totals
   - Save invoice

4. **View & Export**
   - View created invoices from dashboard
   - Export to PDF for sharing/printing
   - Print directly from browser

### Key Features Explained

#### Multiple Product Specifications
- Each product can have multiple descriptions and prices
- Useful for products with different variants or specifications
- Each specification contributes to the total calculation

#### Fee Structure
- **Goods Total**: Sum of (Price × Quantity) for all specifications
- **Procurement Fee**: Configurable percentage of goods total
- **Express Fee**: Individual fee per product (not percentage-based)
- **Total Yuan**: Goods + Procurement Fee + Express Fee
- **Total Naira**: Total Yuan × Exchange Rate

#### Dynamic Calculations
- All totals update automatically as you input data
- Real-time currency conversion
- Instant fee calculations

## Customization

### Changing Brand Colors
Edit the CSS variables in any PHP file:
```css
:root {
    --gold: #FFD700;        /* Change gold color */
    --green: #228B22;       /* Change green color */
    --dark-green: #006400;  /* Change dark green */
}
```

### Database Configuration
Edit `config.php` to change database settings:
```php
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'ybt_procurement';
```

## Troubleshooting

### Common Issues

1. **Database Connection Error**
   - Ensure MySQL is running in XAMPP
   - Check database credentials in `config.php`
   - Verify database exists and tables are created

2. **Image Upload Issues**
   - Check `uploads/` directory exists
   - Ensure directory has write permissions
   - Verify file size limits in PHP configuration

3. **PDF Export Not Working**
   - Ensure all invoice data is properly saved
   - Check browser's print functionality
   - For advanced PDF features, consider installing DomPDF library

### Support
For technical support or customization requests, please refer to the code comments or contact your developer.

## Security Notes

- This system is designed for localhost/internal use
- For production deployment, implement proper security measures:
  - Input validation and sanitization
  - User authentication and authorization
  - HTTPS encryption
  - Regular security updates

## License

This project is created for YBT PROCUREMENT internal use.