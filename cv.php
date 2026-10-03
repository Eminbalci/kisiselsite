<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

// Dil kontrolü
$lang = get_lang();

$settings = get_settings($pdo);

// Verileri çekme
// Eğitim
$stmt = $pdo->prepare("SELECT * FROM timeline WHERE type = 'edu' ORDER BY display_order ASC, date_range DESC");
$stmt->execute();
$education = $stmt->fetchAll();

// Deneyim
$stmt = $pdo->prepare("SELECT * FROM timeline WHERE type = 'exp' ORDER BY display_order ASC, date_range DESC");
$stmt->execute();
$experience = $stmt->fetchAll();

// Yetenekler
$stmt = $pdo->prepare("SELECT * FROM skills ORDER BY category ASC, percentage DESC");
$stmt->execute();
$all_skills = $stmt->fetchAll();

// Yetenekleri kategorilere ayır
$skills_by_category = [];
foreach ($all_skills as $skill) {
    $skills_by_category[$skill['category']][] = $skill;
}

// Tarih çeviri yardımcı fonksiyonu (Türkçe ay isimlerini İngilizceye çevirir)
function translate_date_string(?string $date_str): string {
    if (empty($date_str)) {
        return '';
    }
    $lang = get_lang();
    if ($lang !== 'en') {
        return $date_str;
    }
    
    $tr_months = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık', 'Devam Ediyor', 'Yatay Geçiş'];
    $en_months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December', 'Present', 'Transferred'];
    
    $tr_months_lower = ['ocak', 'şubat', 'mart', 'nisan', 'mayıs', 'haziran', 'temmuz', 'ağustos', 'eylül', 'ekim', 'kasım', 'aralık', 'devam ediyor', 'yatay geçiş'];
    
    $date_str = str_ireplace($tr_months, $en_months, $date_str);
    $date_str = str_ireplace($tr_months_lower, $en_months, $date_str); // Case insensitive fallback
    
    return ucfirst($date_str);
}

// İsim, Ünvan vb.
$name = __((string)($settings['admin_name'] ?? 'İsimsiz'), (string)($settings['admin_name_en'] ?? ''));
$title = __((string)($settings['admin_title'] ?? ''), (string)($settings['admin_title_en'] ?? ''));
$about = __((string)($settings['about_text'] ?? ''), (string)($settings['about_text_en'] ?? ''));

$email = (string)($settings['email'] ?? '');
$linkedin = (string)($settings['linkedin_link'] ?? '');
$github = (string)($settings['github_link'] ?? '');
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo escape($name); ?> - CV</title>
    <link rel="stylesheet" href="cv-style.css">
</head>
<body>
    <div class="print-controls">
        <button class="btn-print" onclick="window.print()">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 6px; vertical-align: middle;"><path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
            <?php echo $lang === 'en' ? 'Print / Download PDF' : 'Yazdır / PDF İndir'; ?>
        </button>
    </div>

    <div class="cv-container">
        
        <!-- HEADER -->
        <header class="cv-header">
            <h1 class="cv-name"><?php echo escape($name); ?></h1>
            <div class="cv-title"><?php echo escape($title); ?></div>
            
            <div class="cv-contact">
                <?php if ($email): ?>
                    <span><?php echo escape($email); ?></span>
                <?php endif; ?>
                <?php if ($linkedin): ?>
                    <span><?php echo escape(preg_replace('#^https?://#i', '', rtrim($linkedin, '/'))); ?></span>
                <?php endif; ?>
                <?php if ($github): ?>
                    <span><?php echo escape(preg_replace('#^https?://#i', '', rtrim($github, '/'))); ?></span>
                <?php endif; ?>
            </div>
        </header>

        <!-- ÖZET / HAKKIMDA -->
        <?php if ($about): ?>
        <section class="cv-section">
            <h2 class="cv-section-title"><?php echo $lang === 'en' ? 'Professional Summary' : 'Profesyonel Özet'; ?></h2>
            <div class="cv-summary">
                <?php echo nl2br(escape($about)); ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- İŞ DENEYİMİ -->
        <?php if (count($experience) > 0): ?>
        <section class="cv-section">
            <h2 class="cv-section-title"><?php echo $lang === 'en' ? 'Experience' : 'İş Deneyimi'; ?></h2>
            
            <?php foreach ($experience as $exp): ?>
                <div class="cv-item">
                    <div class="cv-item-header">
                        <span class="cv-item-title"><?php echo escape(__((string)$exp['title'], (string)($exp['title_en'] ?? ''))); ?></span>
                        <span class="cv-item-date"><?php echo escape(translate_date_string((string)$exp['date_range'])); ?></span>
                    </div>
                    <div class="cv-item-subtitle"><?php echo escape(__((string)$exp['institution'], (string)($exp['institution_en'] ?? ''))); ?></div>
                    <?php if (!empty($exp['description'])): ?>
                        <div class="cv-item-desc">
                            <?php echo nl2br(escape(__((string)$exp['description'], (string)($exp['description_en'] ?? '')))); ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>

        <!-- EĞİTİM -->
        <?php if (count($education) > 0): ?>
        <section class="cv-section">
            <h2 class="cv-section-title"><?php echo $lang === 'en' ? 'Education' : 'Eğitim'; ?></h2>
            
            <?php foreach ($education as $edu): ?>
                <div class="cv-item">
                    <div class="cv-item-header">
                        <span class="cv-item-title"><?php echo escape(__((string)$edu['title'], (string)($edu['title_en'] ?? ''))); ?></span>
                        <span class="cv-item-date"><?php echo escape(translate_date_string((string)$edu['date_range'])); ?></span>
                    </div>
                    <div class="cv-item-subtitle"><?php echo escape(__((string)$edu['institution'], (string)($edu['institution_en'] ?? ''))); ?></div>
                    <?php if (!empty($edu['description'])): ?>
                        <div class="cv-item-desc">
                            <?php echo nl2br(escape(__((string)$edu['description'], (string)($edu['description_en'] ?? '')))); ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>

        <!-- PROJELER (PORTFÖY) -->
        <?php
        $stmt = $pdo->query("SELECT * FROM portfolio ORDER BY date_added DESC");
        $projects = $stmt->fetchAll();
        ?>
        <?php if (count($projects) > 0): ?>
        <section class="cv-section">
            <h2 class="cv-section-title"><?php echo $lang === 'en' ? 'Projects' : 'Projeler'; ?></h2>
            
            <?php foreach ($projects as $proj): ?>
                <div class="cv-item">
                    <div class="cv-item-header">
                        <span class="cv-item-title"><?php echo escape($proj['title']); ?></span>
                        <span class="cv-item-date"><?php echo escape(date('m/Y', strtotime($proj['date_added']))); ?></span>
                    </div>
                    <?php if (!empty($proj['project_link'])): ?>
                        <div class="cv-item-subtitle" style="font-size: 8.5pt;">
                            <a href="<?php echo escape(sanitize_url($proj['project_link'])); ?>" target="_blank" rel="noopener noreferrer" style="color: inherit; text-decoration: none;">
                                <?php echo escape(preg_replace('#^https?://#i', '', rtrim($proj['project_link'], '/'))); ?>
                            </a>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($proj['description'])): ?>
                        <div class="cv-item-desc">
                            <?php echo nl2br(escape(__((string)$proj['description'], (string)($proj['description_en'] ?? '')))); ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>

        <!-- SERTIFIKALAR -->
        <?php
        $stmt = $pdo->query("SELECT * FROM certificates ORDER BY date_issued DESC");
        $certificates = $stmt->fetchAll();
        ?>
        <?php if (count($certificates) > 0): ?>
        <section class="cv-section">
            <h2 class="cv-section-title"><?php echo $lang === 'en' ? 'Certificates' : 'Sertifikalar'; ?></h2>
            
            <?php foreach ($certificates as $cert): ?>
                <div class="cv-item">
                    <div class="cv-item-header">
                        <span class="cv-item-title"><?php echo escape(__((string)$cert['title'], (string)($cert['title_en'] ?? ''))); ?></span>
                        <span class="cv-item-date"><?php 
                            $ts = strtotime($cert['date_issued']);
                            echo escape($ts ? date('m/Y', $ts) : translate_date_string($cert['date_issued'])); 
                        ?></span>
                    </div>
                    <div class="cv-item-subtitle" style="font-size: 8.5pt;">
                        <?php echo escape($cert['issuer']); ?>
                        <?php if (!empty($cert['link'])): ?>
                            | <a href="<?php echo escape(sanitize_url($cert['link'])); ?>" target="_blank" rel="noopener noreferrer" style="color: inherit; text-decoration: none;"><?php echo $lang === 'en' ? 'Verify' : 'Dogrula'; ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>

        <!-- YETENEKLER -->
        <?php if (count($skills_by_category) > 0): ?>
        <section class="cv-section">
            <h2 class="cv-section-title"><?php echo $lang === 'en' ? 'Skills' : 'Yetenekler'; ?></h2>
            
            <div class="cv-skills-grid">
                <?php 
                $category_translations = [
                    'dil' => 'Language',
                    'diller' => 'Languages',
                    'yabancı dil' => 'Language',
                    'yabanci dil' => 'Language',
                    'araçlar' => 'Tools',
                    'araclar' => 'Tools',
                    'veritabanı' => 'Database',
                    'veri tabanı' => 'Database',
                    'veri tabani' => 'Database',
                    'veritabanlari' => 'Databases',
                    'veritabanları' => 'Databases',
                    'diğer' => 'Other',
                    'diger' => 'Other',
                    'işletim sistemleri' => 'Operating Systems',
                    '3d modelleme' => '3D Modeling'
                ];
                
                // Fetch dynamic category translations from DB
                $stmt = $pdo->query("SELECT name, name_en FROM skill_categories WHERE name_en IS NOT NULL AND name_en != ''");
                $db_categories = $stmt->fetchAll();
                foreach ($db_categories as $db_cat) {
                    $category_translations[strtolower(trim($db_cat['name']))] = trim($db_cat['name_en']);
                    if (function_exists('mb_strtolower')) {
                        $category_translations[mb_strtolower(trim($db_cat['name']), 'UTF-8')] = trim($db_cat['name_en']);
                    }
                }
                
                foreach ($skills_by_category as $category => $skills): 
                    // Fallback for mb_strtolower if mbstring extension is disabled
                    if (function_exists('mb_strtolower')) {
                        $cat_lower = mb_strtolower(trim($category), 'UTF-8');
                    } else {
                        // Custom Turkish lowercase conversion
                        $cat_lower = str_replace(
                            ['I', 'İ', 'Ş', 'Ğ', 'Ü', 'Ö', 'Ç'], 
                            ['ı', 'i', 'ş', 'ğ', 'ü', 'ö', 'ç'], 
                            trim($category)
                        );
                        $cat_lower = strtolower($cat_lower);
                    }
                    $cat_display = ($lang === 'en' && isset($category_translations[$cat_lower])) ? $category_translations[$cat_lower] : $category;
                ?>
                    <div class="cv-skill-group">
                        <div class="cv-skill-category"><?php echo escape($cat_display); ?>:</div>
                        <div class="cv-skill-list">
                            <?php 
                                $skill_names = array_map(function($s) {
                                    $name = escape(__((string)$s['name'], (string)($s['name_en'] ?? '')));
                                    $percentage = escape((string)$s['percentage']);
                                    return $name . ' (' . $percentage . '/100)';
                                }, $skills);
                                echo implode(' • ', $skill_names);
                            ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- REFERANSLAR -->
        <?php
        $stmt = $pdo->query("SELECT * FROM `references` ORDER BY display_order ASC, id DESC");
        $references = $stmt->fetchAll();
        ?>
        <?php if (count($references) > 0): ?>
        <section class="cv-section" style="page-break-inside: avoid;">
            <h2 class="cv-section-title"><?php echo $lang === 'en' ? 'References' : 'Referanslar'; ?></h2>
            
            <div class="cv-skills-grid">
                <?php foreach ($references as $ref): ?>
                    <div class="cv-skill-group" style="margin-bottom: 10px;">
                        <div class="cv-skill-category" style="font-weight: 600;"><?php echo escape($ref['name']); ?></div>
                        <div class="cv-skill-list" style="font-size: 9pt;">
                            <?php if (!empty($ref['title']) || !empty($ref['company'])): ?>
                                <?php echo escape(__((string)$ref['title'], (string)($ref['title_en'] ?? ''))); ?>
                                <?php echo (!empty($ref['title']) && !empty($ref['company'])) ? ' - ' : ''; ?>
                                <?php echo escape($ref['company']); ?><br>
                            <?php endif; ?>
                            <?php if (!empty($ref['contact_info'])): ?>
                                <span style="color: var(--cv-text-secondary);"><?php echo escape($ref['contact_info']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

    </div>

    <!-- Otomatik yazdırma dialogu açmak isterseniz alttaki satırı açabilirsiniz -->
    <!-- <script>window.onload = function() { window.print(); }</script> -->
</body>
</html>
