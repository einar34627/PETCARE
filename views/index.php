<?php
require_once '../config/database.php';
include 'header.php';

// Gather all statistics in one place
$stats = [
    'users' => $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'user'")->fetch_assoc()['count'],
    'pets' => $conn->query("SELECT COUNT(*) as count FROM pets")->fetch_assoc()['count'],
    'appointments' => $conn->query("SELECT COUNT(*) as count FROM appointments")->fetch_assoc()['count'],
    'vaccinations' => $conn->query("SELECT COUNT(*) as count FROM vaccinations")->fetch_assoc()['count']
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Care Vet Center - Your Trusted Pet Care Partner</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/index.css">
</head>

<body>
<!-- HERO SECTION -->
<section class="hero-section" id="home">
    <div class="container">
        <div class="hero-content">
            <h1 class="hero-title">Your Pet's Health, Our Priority</h1>
            <p class="hero-subtitle">Manage your pet's healthcare journey with our comprehensive digital platform. Everything you need for your furry friend's wellbeing in one place.</p>
            
            <div class="stats-grid">
                <div class="stat-item">
                    <div class="stat-number"><?php echo number_format($stats['users']); ?>+</div>
                    <div class="stat-label">Pet Owners</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?php echo number_format($stats['pets']); ?>+</div>
                    <div class="stat-label">Pets Registered</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?php echo number_format($stats['vaccinations']); ?>+</div>
                    <div class="stat-label">Vaccines Given</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?php echo number_format($stats['appointments']); ?>+</div>
                    <div class="stat-label">Appointments</div>
                </div>
            </div>
        </div>
    </div>
</section>



<!-- FEATURES SECTION -->
<section class="section">
    <div class="container">
        <h2 class="section-title">Key Features</h2>
        <p class="section-subtitle">Everything you need to manage your pet's health and wellbeing</p>
        
        <div class="feature-grid">
            <div class="feature-card">
                <div class="feature-icon">
                    <i class="fas fa-heartbeat"></i>
                </div>
                <h3 class="feature-title">Health Tracking</h3>
                <p class="feature-description">Monitor your pet's health records, vaccinations, and medical history in one secure, accessible place.</p>
            </div>
            
            <div class="feature-card">
                <div class="feature-icon">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <h3 class="feature-title">Appointment Management</h3>
                <p class="feature-description">Schedule and manage vet visits, grooming sessions, and all pet care appointments with ease.</p>
            </div>
            
            <div class="feature-card">
                <div class="feature-icon">
                    <i class="fas fa-bell"></i>
                </div>
                <h3 class="feature-title">Smart Reminders</h3>
                <p class="feature-description">Never miss important dates with automated reminders for medications, vaccinations, and appointments.</p>
            </div>
        </div>
    </div>
</section>

<!-- TESTIMONIALS SECTION -->
<section class="section bg-light">
    <div class="container">
        <h2 class="section-title">What Pet Owners Say</h2>
        <p class="section-subtitle">Join thousands of happy pet owners who trust us with their furry friends</p>
        
        <div class="testimonial-grid">
            <div class="testimonial-card">
                <div class="testimonial-content">
                    <p class="testimonial-text">"This platform has made managing my pet's health so much easier. The reminders are a lifesaver and having all records in one place is incredibly convenient!"</p>
                    <div class="testimonial-author">
                        <img src="../images/userIcon.png" alt="Sarah Johnson" class="testimonial-avatar">
                        <div class="testimonial-info">
                            <h4>Sarah Johnson</h4>
                            <p>Dog Owner</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="testimonial-card">
                <div class="testimonial-content">
                    <p class="testimonial-text">"I love having all my pets' medical records organized and accessible. The appointment scheduling feature has made vet visits completely hassle-free!"</p>
                    <div class="testimonial-author">
                        <img src="../images/userIcon.png" alt="Michael Chen" class="testimonial-avatar">
                        <div class="testimonial-info">
                            <h4>Michael Chen</h4>
                            <p>Cat Owner</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="testimonial-card">
                <div class="testimonial-content">
                    <p class="testimonial-text">"As a multi-pet owner, this platform has been a game-changer. Managing different schedules and health needs has never been easier. Highly recommended!"</p>
                    <div class="testimonial-author">
                        <img src="../images/userIcon.png" alt="Emily Davis" class="testimonial-avatar">
                        <div class="testimonial-info">
                            <h4>Emily Davis</h4>
                            <p>Multi-pet Owner</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- SERVICES SECTION -->
<section class="section" id="services">
    <div class="container">
        <h2 class="section-title">Our Services</h2>
        <p class="section-subtitle">Comprehensive care solutions for your beloved pets</p>
        
        <div class="services-grid">
            <div class="service-card">
                <img src="../images/serviceMedical.png" alt="Medical Records" class="service-image">
                <div class="service-content">
                    <h3 class="service-title">Medical Records</h3>
                    <p class="service-description">Secure digital storage for all your pet's medical information and history.</p>
                </div>
            </div>
            
            <div class="service-card">
                <img src="../images/Vaccination Tracking.png" alt="Vaccinations" class="service-image">
                <div class="service-content">
                    <h3 class="service-title">Vaccination Tracking</h3>
                    <p class="service-description">Complete tracking of all vaccinations with automatic due date reminders.</p>
                </div>
            </div>
            
            <div class="service-card">
                <img src="../images/Appointment Booking.png" alt="Appointments" class="service-image">
                <div class="service-content">
                    <h3 class="service-title">Appointment Booking</h3>
                    <p class="service-description">Easy scheduling system for all your pet care service appointments.</p>
                </div>
            </div>
            
            <div class="service-card">
                <img src="../images/Pet Community.png" alt="Community" class="service-image">
                <div class="service-content">
                    <h3 class="service-title">Pet Community</h3>
                    <p class="service-description">Connect with other pet owners, share experiences and get support.</p>
                </div>
            </div>
        </div>
        
        <div class="services-grid mt-5">
            <div class="service-card">
                <div class="service-content text-center">
                    <div class="feature-icon" style="margin-bottom: 1.5rem;">
                        <i class="fas fa-stethoscope"></i>
                    </div>
                    <h3 class="service-title">Medical Care</h3>
                    <ul class="feature-list text-start" style="list-style: none; padding: 0;">
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check-circle text-success me-2"></i>Regular Health Check-ups</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check-circle text-success me-2"></i>Diagnostic Services</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check-circle text-success me-2"></i>Treatment Plans</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check-circle text-success me-2"></i>Emergency Care</li>
                    </ul>
                </div>
            </div>
            
            <div class="service-card">
                <div class="service-content text-center">
                    <div class="feature-icon" style="margin-bottom: 1.5rem;">
                        <i class="fas fa-syringe"></i>
                    </div>
                    <h3 class="service-title">Vaccinations</h3>
                    <ul class="feature-list text-start" style="list-style: none; padding: 0;">
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check-circle text-success me-2"></i>Core Vaccinations</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check-circle text-success me-2"></i>Booster Shots</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check-circle text-success me-2"></i>Vaccination Records</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check-circle text-success me-2"></i>Schedule Management</li>
                    </ul>
                </div>
            </div>
            
            <div class="service-card">
                <div class="service-content text-center">
                    <div class="feature-icon" style="margin-bottom: 1.5rem;">
                        <i class="fas fa-cut"></i>
                    </div>
                    <h3 class="service-title">Grooming Services</h3>
                    <ul class="feature-list text-start" style="list-style: none; padding: 0;">
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check-circle text-success me-2"></i>Bath & Brush</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check-circle text-success me-2"></i>Hair Trimming</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check-circle text-success me-2"></i>Nail Clipping</li>
                        <li style="margin-bottom: 0.8rem;"><i class="fas fa-check-circle text-success me-2"></i>Ear Cleaning</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ABOUT SECTION -->
<section class="about-hero" id="about">
    <div class="container">
        <h1 class="about-title">About Us</h1>
        <p class="about-subtitle">Dedicated to providing the best care for your furry family members</p>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="about-content">
            <div class="about-text">
                <h3>Welcome to Our Pet Care Management System</h3>
                <p>Our platform is designed to revolutionize how pet owners manage their furry companions' health and wellbeing. We understand that pets are more than just animals - they're family members who deserve the best care possible.</p>
                
                <p>Our comprehensive system brings together all aspects of pet care into one intuitive platform. From medical records and vaccination tracking to appointment scheduling and community support, we've created a seamless experience for both pet owners and veterinary professionals.</p>
                
                <h3>What We Do</h3>
                <p>We provide a digital ecosystem that connects pet owners with veterinary services, health tracking tools, and a supportive community. Our platform enables you to:</p>
            </div>
            
            <div class="about-features">
                <div class="about-feature">
                    <div class="about-feature-icon">
                        <i class="fas fa-file-medical"></i>
                    </div>
                    <h4 class="about-feature-title">Digital Health Records</h4>
                    <p class="about-feature-description">Maintain complete medical histories, vaccination records, and treatment plans in one secure location.</p>
                </div>
                
                <div class="about-feature">
                    <div class="about-feature-icon">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <h4 class="about-feature-title">Smart Scheduling</h4>
                    <p class="about-feature-description">Book appointments, set reminders, and manage your pet's care schedule with ease.</p>
                </div>
                
                <div class="about-feature">
                    <div class="about-feature-icon">
                        <i class="fas fa-bell"></i>
                    </div>
                    <h4 class="about-feature-title">Automated Reminders</h4>
                    <p class="about-feature-description">Never miss important dates for vaccinations, medications, or vet appointments.</p>
                </div>
                
                <div class="about-feature">
                    <div class="about-feature-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <h4 class="about-feature-title">Community Network</h4>
                    <p class="about-feature-description">Connect with other pet owners, share experiences, and get support from the community.</p>
                </div>
            </div>
            
            <div class="about-text">
                <h3>Our Vision</h3>
                <p>We believe that every pet deserves access to quality healthcare and that every pet owner should have the tools they need to provide the best care possible. Through technology and community, we're building a future where pet healthcare is accessible, organized, and stress-free for everyone involved.</p>
                
                <p>Join us in creating a better world for our furry friends - where their health and happiness are always the top priority.</p>
            </div>
        </div>
    </div>
</section>

<section class="section bg-light">
    <div class="container">
        <h2 class="section-title">Why Choose Us</h2>
        <p class="section-subtitle">We're committed to providing the best experience for you and your pets</p>
        
        <div class="why-us-grid">
            <div class="why-us-card">
                <div class="why-us-icon">
                    <i class="fas fa-laptop-medical"></i>
                </div>
                <h3 class="why-us-title">Digital Health Records</h3>
                <p class="why-us-description">Secure and accessible pet health information available anytime, anywhere at your fingertips.</p>
            </div>
            
            <div class="why-us-card">
                <div class="why-us-icon">
                    <i class="fas fa-bell"></i>
                </div>
                <h3 class="why-us-title">Smart Reminders</h3>
                <p class="why-us-description">Never miss important appointments or medication schedules with our intelligent reminder system.</p>
            </div>
            
            <div class="why-us-card">
                <div class="why-us-icon">
                    <i class="fas fa-comments"></i>
                </div>
                <h3 class="why-us-title">Community Support</h3>
                <p class="why-us-description">Connect with other pet owners, share experiences and get advice from our supportive community.</p>
            </div>
            
            <div class="why-us-card">
                <div class="why-us-icon">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <h3 class="why-us-title">Trusted Professionals</h3>
                <p class="why-us-description">Partnered with certified veterinarians and pet care experts to ensure the best care for your pets.</p>
            </div>
        </div>
    </div>
</section>

<!-- CTA SECTION (MOVED TO TOP) -->
<section class="cta-section">
    <div class="container">
        <h2 class="cta-title">Ready to Get Started?</h2>
        <p class="cta-subtitle">Join our pet care community today and give your pet the care they deserve.</p>
        <button class="cta-button" id="registerFinalBtn">Get Started Now</button>
    </div>
</section>

<section class="section mission-section">
    <div class="container">
        <div class="mission-content">
            <div class="mission-text">
                <h2>Our Mission</h2>
                <p class="lead">To revolutionize pet healthcare management through innovative technology and a caring community.</p>
                <p>We understand that pets are family, and their health and happiness are paramount. Our comprehensive system brings together pet owners, veterinarians, and pet care professionals to ensure the best possible care for your furry friends.</p>
                
                <div class="mission-points">
                    <div class="mission-point">
                        <i class="fas fa-check-circle"></i>
                        <div>
                            <h5>Professional Care</h5>
                            <p>Expert guidance and support when you need it most</p>
                        </div>
                    </div>
                    
                    <div class="mission-point">
                        <i class="fas fa-check-circle"></i>
                        <div>
                            <h5>24/7 Support</h5>
                            <p>Always here to help you and your pets, day or night</p>
                        </div>
                    </div>
                    
                    <div class="mission-point">
                        <i class="fas fa-check-circle"></i>
                        <div>
                            <h5>Innovative Solutions</h5>
                            <p>Cutting-edge technology to simplify pet care management</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="mission-image">
                <img src="../images/ourMission.png" alt="Our Mission">
            </div>
        </div>
    </div>
</section>

<?php include 'footer.php'; ?>

<script>
document.addEventListener("DOMContentLoaded", function() {
    var registerBtn = document.getElementById('registerFinalBtn');
    if (registerBtn) {
        registerBtn.onclick = function() {
            var modal = document.getElementById('registerModal');
            if (modal) {
                var registerModal = new bootstrap.Modal(modal, {});
                registerModal.show();
            }
        };
    }
    
    // Add scroll animations
    const observerOptions = {
        threshold: 0.1,
        rootMargin: '0px 0px -50px 0px'
    };
    
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.style.opacity = '1';
                entry.target.style.transform = 'translateY(0)';
            }
        });
    }, observerOptions);
    
    // Observe all feature cards, service cards, and testimonial cards
    document.querySelectorAll('.feature-card, .service-card, .testimonial-card, .about-feature').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
        observer.observe(card);
    });
});
</script>
</body>
</html>