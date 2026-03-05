<?php
require_once 'includes/init.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="page">
        <?php include 'includes/nav.php'; ?>
        
        <main id="main-content" class="main-content">
            <!-- Breadcrumb -->
            <nav class="breadcrumb" aria-label="Breadcrumb">
                <a href="index.php">Home</a>
                <span class="breadcrumb-separator">›</span>
                <span class="breadcrumb-current">Contact Us</span>
            </nav>
            
            <h1>Contact Us</h1>
            
            <div class="contact-container">
                <div class="contact-info-card" style="width: 100%; max-width: none;">
                    <h2>Get in Touch</h2>
                    <p>Have questions or need assistance? Reach out to us directly.</p>
                    
                    <div class="contact-methods" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 2rem; margin-top: 2rem;">
                        <div class="contact-method">
                            <span class="method-icon" style="font-size: 2.5rem; display: block; margin-bottom: 1rem;">📧</span>
                            <div class="method-details">
                                <h3 style="margin-bottom: 0.5rem;">Email Support</h3>
                                <p style="margin: 0;"><a href="mailto:support@gitlancerhub.com" style="color: var(--primary-color); text-decoration: none; font-weight: 500;">support@gitlancerhub.com</a></p>
                                <p style="font-size: 0.9em; color: var(--text-light); margin-top: 0.5rem;">We usually reply within 24 hours.</p>
                            </div>
                        </div>
                        
                        <div class="contact-method">
                            <span class="method-icon" style="font-size: 2.5rem; display: block; margin-bottom: 1rem;">📞</span>
                            <div class="method-details">
                                <h3 style="margin-bottom: 0.5rem;">Phone</h3>
                                <p style="margin: 0;"><a href="tel:+15551234567" style="color: var(--primary-color); text-decoration: none; font-weight: 500;">+970 598260008</a></p>
                                <p style="font-size: 0.9em; color: var(--text-light); margin-top: 0.5rem;">Sun-The, 9am - 5pm EST</p>
                            </div>
                        </div>

                        <div class="contact-method">
                            <span class="method-icon" style="font-size: 2.5rem; display: block; margin-bottom: 1rem;">📍</span>
                            <div class="method-details">
                                <h3 style="margin-bottom: 0.5rem;">Office Address</h3>
                                <p style="margin: 0;">123 GitLancerHub <br>Halhul, Hebron</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>
