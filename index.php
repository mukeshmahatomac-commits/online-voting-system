
<?php
$candidates = [
    [
        'name' => 'Mukesh Mahato',
        'symbol' => 'Car',
        'photo' => 'assets/images/mukesh.jpg',
        'symbol_image' => 'assets/images/symbols/car.png'
    ],
    [
        'name' => 'Roshan Sah',
        'symbol' => 'Laptop',
        'photo' => 'assets/images/roshan.jpg',
        'symbol_image' => 'assets/images/symbols/laptop.png'
    ],
    [
        'name' => 'Mandip Yadav',
        'symbol' => 'Bus',
        'photo' => 'assets/images/mandip.jpg',
        'symbol_image' => 'assets/images/symbols/bus.png'
    ],
    [
        'name' => 'Samir Sah',
        'symbol' => 'Helicopter',
        'photo' => 'assets/images/samir.jpg',
        'symbol_image' => 'assets/images/symbols/helicopter.png'
    ]
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="VoteSphere — A Better Tomorrow Begins With Your Vote. Together We Choose. Together We Rise.">

    <meta name="theme-color" content="#C2183A">

    <title>VoteSphere | Together We Choose. Together We Rise.</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

<!-- HEADER -->

<header class="site-header">
    <div class="container header-inner">

        <a href="index.php" class="logo">
            <span class="logo-icon">🗳️</span>
            Vote<span>Sphere</span>
        </a>

        <nav class="nav-links" id="navLinks">
            <a href="#home">Home</a>
            <a href="#elections">Elections</a>
            <a href="#candidates">Candidates</a>
            <a href="#about">About</a>
            <a href="#portals">Portals</a>
        </nav>

        <div class="header-actions">

            <a href="voter/login.php" class="btn btn-outline">
                Sign In
            </a>

            <a href="voter/register.php" class="btn btn-blue">
                Join Now
            </a>

            <button
                class="menu-toggle"
                id="menuToggle"
                aria-label="Toggle navigation"
                aria-expanded="false"
            >
                ☰
            </button>

        </div>

    </div>
</header>


<main>

<!-- HERO SECTION -->

<section class="hero" id="home">

    <div class="container hero-content">

        <div class="hero-text">

            <div class="hero-label">
                <span>✦</span>
                THE FUTURE OF DIGITAL VOTING
            </div>

            <h1>
                A Better Tomorrow
                <span>Begins With Your Vote.</span>
                Together We Choose.
                <span>Together We Rise.</span>
            </h1>

            <p>
                Every vote represents a voice, every choice creates an
                opportunity, and every decision helps shape our future.
                Join VoteSphere and be part of the change.
            </p>

            <div class="hero-buttons">

                <a href="voter/register.php" class="btn btn-blue">
                    Get Started <span>→</span>
                </a>

                <a href="#elections" class="btn btn-outline">
                    Explore Platform
                </a>

            </div>

        </div>


        <!-- MAIN HERO IMAGE -->

        <div class="hero-visual">

            <div class="hero-image-card">

                <img
                    src="assets/images/voting-hero.png"
                    alt="VoteSphere ballot box and digital voting illustration"
                >

            </div>

            <!-- FLOATING LABELS -->

            <div class="hero-floating one">
                ✓ Your Voice Counts
            </div>

            <div class="hero-floating two">
                ✦ Vote with Confidence
            </div>

        </div>

    </div>

</section>


<!-- QUICK ACCESS FEATURE BAR -->

<section class="quick-access">

    <div class="container">

        <div class="quick-access-grid">

            <a href="voter/login.php" class="quick-access-card">
                <span class="quick-access-icon">🗳️</span>
                <strong>Cast Your Vote</strong>
                <small>Participate in elections</small>
            </a>

            <a href="#candidates" class="quick-access-card">
                <span class="quick-access-icon">👥</span>
                <strong>Candidates</strong>
                <small>Explore candidate profiles</small>
            </a>

            <a href="results.php" class="quick-access-card">
                <span class="quick-access-icon">📊</span>
                <strong>Election Results</strong>
                <small>View published results</small>
            </a>

            <a href="#elections" class="quick-access-card">
                <span class="quick-access-icon">📅</span>
                <strong>All Elections</strong>
                <small>Explore election types</small>
            </a>

            <a href="voter/register.php" class="quick-access-card">
                <span class="quick-access-icon">✨</span>
                <strong>Register</strong>
                <small>Create your voter account</small>
            </a>

            <a href="voter/login.php" class="quick-access-card">
                <span class="quick-access-icon">👤</span>
                <strong>My Account</strong>
                <small>Access your dashboard</small>
            </a>

        </div>

    </div>

</section>


<!-- ELECTION CATEGORIES -->

<section class="categories" id="elections">

    <div class="container">

        <div class="section-heading">

            <span class="section-tag">
                Election Categories
            </span>

            <h2>One Platform. Many Possibilities.</h2>

            <p>
                Support different types of elections through one
                adaptable platform.
            </p>

        </div>


        <div class="category-grid">

            <article class="category-card">

                <div class="category-icon">🏛️</div>

                <h3>National Elections</h3>

                <p>
                    Designed for nationwide election workflows.
                </p>

            </article>


            <article class="category-card">

                <div class="category-icon">🏙️</div>

                <h3>Local Elections</h3>

                <p>
                    Support local and community-level elections.
                </p>

            </article>


            <article class="category-card">

                <div class="category-icon">🤝</div>

                <h3>Party Elections</h3>

                <p>
                    Organize internal political party elections.
                </p>

            </article>


            <article class="category-card">

                <div class="category-icon">🏢</div>

                <h3>Organization Elections</h3>

                <p>
                    Voting for schools, clubs and institutions.
                </p>

            </article>

        </div>

    </div>

</section>


<!-- CANDIDATES -->

<section class="candidates" id="candidates">

    <div class="container">

        <div class="section-heading">

            <span class="section-tag">
                Meet the Candidates
            </span>

            <h2>Know Your Candidates</h2>

            <p>
                Explore candidate profiles and their assigned
                election symbols.
            </p>

        </div>


        <div class="candidate-grid">

            <?php foreach ($candidates as $candidate): ?>

                <article class="candidate-card">

                    <div class="candidate-photo">

                        <img
                            src="<?= htmlspecialchars($candidate['photo'], ENT_QUOTES, 'UTF-8') ?>"
                            alt="<?= htmlspecialchars($candidate['name'], ENT_QUOTES, 'UTF-8') ?>"
                            loading="lazy"
                        >

                    </div>


                    <div class="candidate-info">

                        <h3>
                            <?= htmlspecialchars($candidate['name'], ENT_QUOTES, 'UTF-8') ?>
                        </h3>

                        <p class="candidate-position">
                            Election Candidate
                        </p>

                        <p class="candidate-agenda">
                            Explore the candidate profile and learn
                            more about their participation.
                        </p>


                        <div class="candidate-symbol">

                            <img
                                src="<?= htmlspecialchars($candidate['symbol_image'], ENT_QUOTES, 'UTF-8') ?>"
                                alt="<?= htmlspecialchars($candidate['symbol'], ENT_QUOTES, 'UTF-8') ?> symbol"
                                loading="lazy"
                            >

                            <span>
                                <?= htmlspecialchars($candidate['symbol'], ENT_QUOTES, 'UTF-8') ?> Symbol
                            </span>

                        </div>


                        <a href="voter/login.php" class="btn btn-blue">
                            Vote Now →
                        </a>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    </div>

</section>


<!-- ABOUT VOTESPHERE -->

<section class="about" id="about">

    <div class="container about-content">

        <!-- SAME IMAGE AS HERO -->

        <div class="about-visual">

            <img
                src="assets/images/voting-hero.png"
                alt="VoteSphere ballot box and digital democracy"
                loading="lazy"
            >

        </div>


        <div class="about-text">

            <span class="section-tag">
                About VoteSphere
            </span>

            <h2>
                Making Every Vote Count.
            </h2>

            <p>
                VoteSphere is an independent digital voting platform
                designed to support different types of elections
                through one adaptable system.
            </p>

            <p>
                Our vision is to make election management more
                organized and accessible for voters, candidates
                and administrators.
            </p>


            <div class="about-points">

                <div class="about-point">
                    <span>✓</span>
                    Easy-to-use voter interface
                </div>

                <div class="about-point">
                    <span>✓</span>
                    Dedicated user portals
                </div>

                <div class="about-point">
                    <span>✓</span>
                    Organized election information
                </div>

                <div class="about-point">
                    <span>✓</span>
                    Database-connected results
                </div>

            </div>

        </div>

    </div>

</section>


<!-- USER PORTALS -->

<section class="portals" id="portals">

    <div class="container">

        <div class="section-heading">

            <span class="section-tag">
                Access Your Portal
            </span>

            <h2>One Platform, Three Portals.</h2>

            <p>
                Dedicated access for everyone involved in
                the election process.
            </p>

        </div>


        <div class="portal-grid">

            <article class="portal-card">

                <div class="portal-icon">👤</div>

                <h3>Voter Portal</h3>

                <p>
                    Register, sign in and access your voter dashboard.
                </p>

                <a href="voter/login.php" class="btn btn-blue">
                    Voter Login →
                </a>

            </article>


            <article class="portal-card">

                <div class="portal-icon">🎖️</div>

                <h3>Candidate Portal</h3>

                <p>
                    Access your candidate account and election information.
                </p>

                <a href="candidate/login.php" class="btn btn-primary">
                    Candidate Login →
                </a>

            </article>


            <article class="portal-card">

                <div class="portal-icon">⚙️</div>

                <h3>Admin Portal</h3>

                <p>
                    Manage elections, candidates, approvals and
                    election administration.
                </p>

                <a href="admin/login.php" class="btn btn-cherry">
                    Admin Login →
                </a>

            </article>

        </div>

    </div>

</section>


<!-- FINAL CALL TO ACTION -->

<section class="cta-section">

    <div class="container">

        <div class="cta-box">

            <h2>
                Together We Choose. Together We Rise.
            </h2>

            <p>
                Your voice matters. Become part of a better tomorrow
                with VoteSphere.
            </p>

            <a href="voter/register.php" class="btn btn-lemon">
                Create Your Account →
            </a>

        </div>

    </div>

</section>

</main>


<!-- FOOTER -->

<footer class="site-footer">

    <div class="container">

        <div class="footer-grid">

            <div class="footer-brand">

                <a href="index.php" class="logo" style="color:white">
                    🗳️ Vote<span>Sphere</span>
                </a>

                <p>
                    A modern independent digital voting platform
                    designed to support accessible and organized
                    election experiences.
                </p>

            </div>


            <div class="footer-column">

                <h4>Quick Links</h4>

                <a href="#home">Home</a>
                <a href="#elections">Elections</a>
                <a href="#candidates">Candidates</a>
                <a href="#about">About Us</a>

            </div>


            <div class="footer-column">

                <h4>Account</h4>

                <a href="voter/login.php">Voter Login</a>
                <a href="voter/register.php">Voter Registration</a>
                <a href="candidate/login.php">Candidate Portal</a>
                <a href="admin/login.php">Admin Portal</a>

            </div>

        </div>


        <div class="footer-bottom">

            <span>
                © <?= date('Y') ?> VoteSphere. All rights reserved.
            </span>

            <span>
                Independent development project — not an official
                or certified public election service.
            </span>

        </div>

    </div>

</footer>


<script src="assets/js/app.js"></script>

</body>
</html>
