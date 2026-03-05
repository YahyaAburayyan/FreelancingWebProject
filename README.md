# Freelance Services Marketplace (PHP + MySQL)

A simple freelance services marketplace web app built using **HTML5, CSS, PHP, and MySQL (PDO)**.

## Features
- Role-based accounts: **Client / Freelancer** :contentReference[oaicite:0]{index=0}  
- Browse & search services, service details page :contentReference[oaicite:1]{index=1}  
- Shopping cart (session-based) + multi-step checkout :contentReference[oaicite:2]{index=2}  
- Order management + revision requests + file attachments :contentReference[oaicite:3]{index=3}  

## Tech Stack
- PHP (PDO prepared statements)
- MySQL
- HTML5 + Custom CSS (no frameworks) :contentReference[oaicite:4]{index=4}  

## Database
Database name: `freelance_marketplace` :contentReference[oaicite:5]{index=5}  
Main tables: `users`, `categories`, `services`, `orders`, `revision_requests`, `file_attachments` :contentReference[oaicite:6]{index=6}  

## Notes
- Uses PHP sessions (timeout: **24 hours of inactivity**) :contentReference[oaicite:7]{index=7}  
- Uses cookies for “recently viewed services” (up to 4 IDs, 30 days) :contentReference[oaicite:8]{index=8}  

## Docs
- CSS Styling Requirements (Appendix A) :contentReference[oaicite:9]{index=9}  
- Database Schema (Appendix B) :contentReference[oaicite:10]{index=10}  
