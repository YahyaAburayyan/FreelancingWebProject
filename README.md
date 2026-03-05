# Freelance Services Marketplace (PHP + MySQL)

A simple freelance services marketplace web app built using **HTML5, CSS, PHP, and MySQL (PDO)**.

## Features
- Role-based accounts: **Client / Freelancer**
- Browse & search services, service details page 
- Shopping cart (session-based) + multi-step checkout 
- Order management + revision requests + file attachments  

## Tech Stack
- PHP (PDO prepared statements)
- MySQL
- HTML5 + Custom CSS (no frameworks) 

## Database
Database name: `freelance_marketplace`   
Main tables: `users`, `categories`, `services`, `orders`, `revision_requests`, `file_attachments` 

## Notes
- Uses PHP sessions (timeout: **24 hours of inactivity**) 
- Uses cookies for “recently viewed services” (up to 4 IDs, 30 days) 

## Docs
- CSS Styling Requirements (Appendix A)  
- Database Schema (Appendix B) 
