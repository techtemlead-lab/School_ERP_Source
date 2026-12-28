<?php
/**
 * templates/home_standard.php
 * -----------------------------------------------------------
 * "Standard" — Modern Institutional Heritage
 * Inspired by VNSC, Notre Dame College, Rajuk Uttara, and Ideal School & College.
 */
$std_lang = function_exists('current_lang') ? current_lang() : 'en';
$std_admission_on = function_exists('sp_module_enabled') ? sp_module_enabled('admission') : true;
$std_founded = trim((string) ($ws['founded_year'] ?? ''));
$std_about_text = '';
if (!empty($site_about_content[0]['content'])) {
    $std_about_text = mb_strimwidth(strip_tags((string) $site_about_content[0]['content']), 0, 440, '...');
} elseif (!empty($inst['short_description'])) {
    $std_about_text = (string) $inst['short_description'];
} else {
    $std_about_text = t('about_default_text');
}
?>
<style>
    .std-ribbon {
        background: var(--pub-surface, #f0fdfa);
        border-bottom: 1px solid var(--pub-border, #e2e8f0);
        padding: 10px 5%;
        font-size: 13px;
        color: var(--pub-primary);
    }
    .std-ribbon-inner {
        max-width: 1200px;
        margin: 0 auto;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
    }
    .std-ribbon-meta {
        display: flex;
        align-items: center;
        gap: 16px;
        flex-wrap: wrap;
        font-weight: 700;
    }
    .std-ribbon-meta span {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .std-ribbon-links {
        display: flex;
        align-items: center;
        gap: 14px;
        flex-wrap: wrap;
    }
    .std-ribbon-links a {
        color: var(--pub-primary);
        text-decoration: none;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .std-ribbon-links a:hover {
        text-decoration: underline;
    }

    .std-hero {
        position: relative;
        min-height: 460px;
        background: var(--pub-hero-bg);
        overflow: hidden;
        border-bottom: 4px solid var(--pub-accent);
    }
    .std-slide {
        position: absolute;
        inset: 0;
        opacity: 0;
        transition: opacity 0.65s ease;
        display: flex;
        align-items: center;
        pointer-events: none;
    }
    .std-slide.active {
        opacity: 1;
        z-index: 2;
        pointer-events: auto;
    }
    .std-slide-bg {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .std-slide-scrim {
        position: absolute;
        inset: 0;
        background: linear-gradient(100deg, rgba(15, 23, 42, 0.88) 0%, rgba(15, 23, 42, 0.66) 54%, rgba(15, 23, 42, 0.32) 100%);
    }
    .std-slide-inner {
        position: relative;
        z-index: 2;
        max-width: 1200px;
        width: 100%;
        margin: 0 auto;
        padding: 48px 24px;
        color: #ffffff;
    }
    .std-hero-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 6px 14px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.14);
        border: 1px solid rgba(255, 255, 255, 0.28);
        color: #ffffff;
        font-size: 12.5px;
        font-weight: 700;
        letter-spacing: 0.3px;
        margin-bottom: 14px;
    }
    .std-slide-inner h2 {
        font-size: clamp(26px, 3.6vw, 44px);
        font-weight: 800;
        line-height: 1.2;
        margin: 0 0 12px;
        max-width: 720px;
        color: #ffffff;
    }
    .std-slide-inner p {
        font-size: 16px;
        line-height: 1.65;
        color: rgba(255, 255, 255, 0.92);
        max-width: 620px;
        margin: 0 0 24px;
    }
    .std-hero-ctas {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
    }
    .std-btn-hero-ghost {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 18px;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 700;
        text-decoration: none;
        color: #ffffff;
        background: rgba(255, 255, 255, 0.14);
        border: 1.5px solid rgba(255, 255, 255, 0.55);
        transition: background 0.2s;
    }
    .std-btn-hero-ghost:hover {
        background: rgba(255, 255, 255, 0.24);
        color: #ffffff;
    }
    .std-slider-dots {
        position: absolute;
        bottom: 18px;
        left: 50%;
        transform: translateX(-50%);
        z-index: 4;
        display: flex;
        gap: 8px;
    }
    .std-dot {
        width: 10px;
        height: 10px;
        border-radius: 999px;
        border: 0;
        background: rgba(255, 255, 255, 0.45);
        cursor: pointer;
        padding: 0;
    }
    .std-dot.active {
        width: 28px;
        background: var(--pub-accent);
    }

    .std-wrap {
        max-width: 1200px;
        margin: 0 auto;
        padding: 0 20px;
    }
    .std-sec {
        padding-top: 40px;
    }
    .std-kpi-bar {
        margin-top: -28px;
        position: relative;
        z-index: 6;
        background: #ffffff;
        border: 1px solid var(--pub-border);
        border-top: 4px solid var(--pub-primary);
        border-radius: 14px;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.08);
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
    .std-kpi-item {
        padding: 20px 16px;
        text-align: center;
        border-right: 1px solid var(--pub-border);
    }
    .std-kpi-item:last-child {
        border-right: none;
    }
    .std-kpi-val {
        font-size: clamp(24px, 2.8vw, 34px);
        font-weight: 800;
        color: var(--pub-primary);
        line-height: 1.15;
    }
    .std-kpi-lbl {
        font-size: 13px;
        font-weight: 700;
        color: var(--pub-muted);
        margin-top: 6px;
    }

    .std-split {
        display: grid;
        grid-template-columns: 1.25fr 0.95fr;
        gap: 24px;
        align-items: start;
    }
    .std-col-stack {
        display: grid;
        gap: 22px;
        min-width: 0;
    }
    .std-msg-card {
        background: #ffffff;
        border: 1px solid var(--pub-border);
        border-left: 4px solid var(--pub-primary);
        border-radius: 12px;
        padding: 20px;
        box-shadow: var(--pub-shadow);
    }
    .std-msg-top {
        display: flex;
        align-items: center;
        gap: 14px;
        margin-bottom: 12px;
    }
    .std-msg-avatar {
        width: 68px;
        height: 76px;
        border-radius: 10px;
        object-fit: cover;
        border: 2px solid var(--pub-accent);
        flex-shrink: 0;
    }
    .std-msg-avatar-fallback {
        width: 68px;
        height: 76px;
        border-radius: 10px;
        background: var(--pub-surface);
        color: var(--pub-primary);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        flex-shrink: 0;
    }
    .std-notice-item {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 11px 0;
        border-bottom: 1px solid #f1f5f9;
    }
    .std-notice-item:last-child {
        border-bottom: none;
        padding-bottom: 0;
    }
    .std-date-box {
        min-width: 54px;
        padding: 6px 8px;
        border-radius: 8px;
        background: var(--pub-surface);
        color: var(--pub-primary);
        text-align: center;
        flex-shrink: 0;
        border: 1px solid rgba(15, 23, 42, 0.08);
    }
    .std-date-box strong {
        display: block;
        font-size: 17px;
        line-height: 1.1;
    }
    .std-date-box span {
        font-size: 11px;
        font-weight: 700;
        color: var(--pub-muted);
    }

    .std-link-list {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 8px;
    }
    .std-link-list a {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 10px 12px;
        border-radius: 8px;
        background: #f8fafc;
        border: 1px solid var(--pub-border);
        color: var(--pub-primary);
        text-decoration: none;
        font-size: 13.5px;
        font-weight: 700;
        transition: border-color 0.2s, background 0.2s;
    }
    .std-link-list a:hover {
        background: var(--pub-surface);
        border-color: var(--pub-primary);
    }

    .std-wing-card {
        background: #ffffff;
        border: 1px solid var(--pub-border);
        border-radius: 14px;
        overflow: hidden;
        box-shadow: var(--pub-shadow);
        display: flex;
        flex-direction: column;
    }
    .std-wing-img {
        width: 100%;
        height: 150px;
        object-fit: cover;
        display: block;
        background: var(--pub-surface);
    }
    .std-wing-body {
        padding: 18px;
        flex: 1;
    }
    .std-gallery-card {
        display: block;
        background: #ffffff;
        border: 1px solid var(--pub-border);
        border-radius: 12px;
        overflow: hidden;
        text-decoration: none;
        box-shadow: var(--pub-shadow);
        transition: transform 0.2s ease;
    }
    .std-gallery-card:hover {
        transform: translateY(-3px);
    }
    .std-gallery-card img {
        width: 100%;
        height: 175px;
        object-fit: cover;
        display: block;
    }
    .std-gallery-cap {
        padding: 10px 14px;
        font-size: 13px;
        font-weight: 700;
        color: var(--pub-primary);
    }

    @media (max-width: 992px) {
        .std-split {
            grid-template-columns: 1fr;
        }
        .std-kpi-bar {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            margin-top: 20px;
        }
        .std-kpi-item:nth-child(2n) {
            border-right: none;
        }
        .std-kpi-item:nth-child(1),
        .std-kpi-item:nth-child(2) {
            border-bottom: 1px solid var(--pub-border);
        }
    }
    @media (max-width: 640px) {
        .std-hero {
            min-height: 390px;
        }
        .std-slide-inner {
            padding: 32px 16px;
        }
        .std-wrap {
            padding: 0 14px;
        }
    }
</style>

<!-- Institutional Sub-Ribbon -->
<div class="std-ribbon">
    <div class="std-ribbon-inner">
        <div class="std-ribbon-meta">
            <span><i class="fa-solid fa-landmark" aria-hidden="true"></i> <?php echo t('eiin_label'); ?>: <?php echo ws_e(!empty($inst['eiin_no']) ? $inst['eiin_no'] : '123456'); ?></span>
            <?php if (!empty($inst['emis_no'])): ?>
                <span><i class="fa-solid fa-id-card" aria-hidden="true"></i> <?php echo t('emis_label'); ?>: <?php echo ws_e($inst['emis_no']); ?></span>
            <?php endif; ?>
            <?php if ($std_founded !== ''): ?>
                <span><i class="fa-solid fa-calendar-check" aria-hidden="true"></i> <?php echo t('founded_lbl'); ?>: <?php echo ws_e($std_founded); ?></span>
            <?php endif; ?>
            <span><i class="fa-solid fa-building" aria-hidden="true"></i> <?php echo max(1, count($site_branches)); ?> <?php echo t('open_branches_lbl'); ?></span>
        </div>
        <div class="std-ribbon-links">
            <a href="academic_result.php"><i class="fa-solid fa-square-poll-vertical" aria-hidden="true"></i> <?php echo t('exam_results_btn'); ?></a>
            <a href="notices.php"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i> <?php echo t('notice_archive_btn'); ?></a>
            <a href="academics.php#downloads"><i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i> <?php echo t('nav_syllabus_downloads'); ?></a>
            <?php if ($std_admission_on): ?>
                <a href="admission_form.php"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> <?php echo t('admission_apply_btn'); ?></a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Crisp Heritage Hero Slider -->
<section class="std-hero" id="stdHeroSlider">
    <?php if ($site_sliders): foreach ($site_sliders as $idx => $s):
        $sBtnLink = !empty($s['button_link']) ? erp_safe_url($s['button_link'], true) : '';
        if (!$std_admission_on && $sBtnLink !== '' && stripos($sBtnLink, 'admission') !== false) {
            $sBtnLink = '';
        }
    ?>
        <div class="std-slide <?php echo $idx === 0 ? 'active' : ''; ?>">
            <img src="<?php echo ws_e($s['image_path']); ?>" alt="<?php echo ws_e($s['title']); ?>" class="std-slide-bg">
            <div class="std-slide-scrim"></div>
            <div class="std-slide-inner">
                <span class="std-hero-eyebrow"><i class="fa-solid fa-award" aria-hidden="true"></i> <?php echo ws_e($inst['institute_name'] ?? 'Your School Name'); ?></span>
                <h2><?php echo ws_e($s['title']); ?></h2>
                <?php if (!empty($s['subtitle'])): ?>
                    <p><?php echo ws_e($s['subtitle']); ?></p>
                <?php endif; ?>
                <div class="std-hero-ctas">
                    <?php if ($std_admission_on): ?>
                        <a href="admission_form.php" class="pub-btn pub-btn-accent"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> <?php echo t('admission_apply_btn'); ?></a>
                    <?php endif; ?>
                    <?php if ($sBtnLink !== '' && !empty($s['button_text'])): ?>
                        <a href="<?php echo ws_e($sBtnLink); ?>" class="pub-btn"><?php echo ws_e($s['button_text']); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    <?php endif; ?>
                    <a href="academic_result.php" class="std-btn-hero-ghost"><i class="fa-solid fa-square-poll-vertical" aria-hidden="true"></i> <?php echo t('exam_results_btn'); ?></a>
                    <a href="notices.php" class="std-btn-hero-ghost"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i> <?php echo t('notice_archive_btn'); ?></a>
                </div>
            </div>
        </div>
    <?php endforeach; else: ?>
        <div class="std-slide active">
            <div class="std-slide-scrim"></div>
            <div class="std-slide-inner">
                <span class="std-hero-eyebrow"><i class="fa-solid fa-building-columns" aria-hidden="true"></i> <?php echo t('eiin_label'); ?>: <?php echo ws_e(!empty($inst['eiin_no']) ? $inst['eiin_no'] : '123456'); ?><?php if (!empty($inst['emis_no'])): ?> | <?php echo t('emis_label'); ?>: <?php echo ws_e($inst['emis_no']); ?><?php endif; ?></span>
                <h2><?php echo ws_e($inst['institute_name'] ?? 'Your School Name'); ?></h2>
                <p><?php echo ws_e(!empty($inst['slogan']) ? $inst['slogan'] : t('about_default_text')); ?></p>
                <div class="std-hero-ctas">
                    <?php if ($std_admission_on): ?>
                        <a href="admission_form.php" class="pub-btn pub-btn-accent"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> <?php echo t('admission_apply_btn'); ?></a>
                    <?php endif; ?>
                    <a href="academic_result.php" class="std-btn-hero-ghost"><i class="fa-solid fa-square-poll-vertical" aria-hidden="true"></i> <?php echo t('exam_results_btn'); ?></a>
                    <a href="notices.php" class="std-btn-hero-ghost"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i> <?php echo t('notice_archive_btn'); ?></a>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <?php if (count($site_sliders) > 1): ?>
        <div class="std-slider-dots" id="stdHeroDots">
            <?php foreach ($site_sliders as $idx => $s): ?>
                <button type="button" class="std-dot <?php echo $idx === 0 ? 'active' : ''; ?>" aria-label="Slide <?php echo $idx + 1; ?>" data-slide="<?php echo $idx; ?>"></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if (isset($hdr_breaking_news_position) && $hdr_breaking_news_position === 'below_hero'):
    site_render_breaking_news_bar($hdr_breaking_news ?? []);
endif; ?>

<!-- Quick KPI Bar -->
<?php if ($show_count_home): ?>
<div class="std-wrap">
    <div class="std-kpi-bar">
        <div class="std-kpi-item">
            <div class="std-kpi-val"><?php echo (int) $student_count; ?>+</div>
            <div class="std-kpi-lbl"><?php echo t('students_label'); ?></div>
        </div>
        <div class="std-kpi-item">
            <div class="std-kpi-val"><?php echo (int) $teacher_count; ?>+</div>
            <div class="std-kpi-lbl"><?php echo t('teachers_label'); ?></div>
        </div>
        <div class="std-kpi-item">
            <div class="std-kpi-val"><?php echo $std_founded !== '' ? ws_e($std_founded) : max(1, count($site_branches)); ?></div>
            <div class="std-kpi-lbl"><?php echo $std_founded !== '' ? t('founded_lbl') : t('open_branches_lbl'); ?></div>
        </div>
        <div class="std-kpi-item">
            <div class="std-kpi-val"><?php echo $pass_rate_display; ?></div>
            <div class="std-kpi-lbl"><?php echo t('pass_rate_lbl'); ?></div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Main 2-Column Institutional Block: Messages + About beside Notice Board + Important Links/Downloads -->
<section class="std-wrap std-sec" id="about">
    <div class="std-split">
        <div class="std-col-stack">
            <div class="pub-card">
                <div class="pub-section-head">
                    <h2><?php echo t('nav_messages'); ?></h2>
                    <?php if (count($site_messages_all) > 1): ?>
                        <a href="messages.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('all_messages'); ?></a>
                    <?php endif; ?>
                </div>
                <?php if ($site_messages): ?>
                    <div style="display:grid;gap:16px;">
                        <?php foreach (array_slice($site_messages, 0, 2) as $hm): ?>
                            <article class="std-msg-card">
                                <div class="std-msg-top">
                                    <?php $stdMsgAv = av_resolve_photo($hm, $ws, true); ?>
                                    <img src="<?php echo ws_e($stdMsgAv['src']); ?>" alt="<?php echo ws_e($hm['name']); ?>" class="std-msg-avatar" onerror="this.onerror=null;this.src='<?php echo ws_e($stdMsgAv['fallback']); ?>';">
                                    <div>
                                        <h3 style="margin:0;font-size:17px;font-weight:800;color:var(--pub-primary);"><?php echo ws_e($hm['name']); ?></h3>
                                        <div style="font-size:13px;font-weight:700;color:var(--pub-accent-ink);margin-top:3px;"><?php echo ws_e($hm['designation']); ?></div>
                                    </div>
                                </div>
                                <p style="margin:0 0 12px;font-size:14px;line-height:1.75;color:#334155;"><?php echo nl2br(ws_e(hm_excerpt($hm['message'], 210))); ?></p>
                                <a href="message_view.php?id=<?php echo (int) $hm['id']; ?>" style="font-size:13.5px;font-weight:700;color:var(--pub-primary);text-decoration:none;"><?php echo t('read_more'); ?> &rarr;</a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="pub-empty"><?php echo t('no_message_found'); ?></div>
                <?php endif; ?>
            </div>

            <div class="pub-card">
                <div class="pub-section-head">
                    <h2><?php echo t('about_heading'); ?></h2>
                    <a href="about.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('read_more'); ?></a>
                </div>
                <p style="font-size:15px;line-height:1.85;color:#334155;margin:0 0 18px;"><?php echo nl2br(ws_e($std_about_text)); ?></p>
                <div style="display:flex;gap:12px;flex-wrap:wrap;">
                    <a href="about.php" class="pub-btn"><?php echo t('read_more'); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    <a href="why_choose.php" class="pub-btn pub-btn-outline"><?php echo t('why_choose_us'); ?></a>
                </div>
            </div>
        </div>

        <aside class="std-col-stack">
            <?php if ($show_notices_home): ?>
            <div class="pub-card">
                <div class="pub-section-head">
                    <h2><?php echo t('latest_notices_heading'); ?></h2>
                    <a href="notices.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
                </div>
                <?php if ($site_notices): foreach ($site_notices as $n): [$nday, $nmon] = site_bn_day_month($n['notice_date']); ?>
                    <div class="std-notice-item">
                        <div class="std-date-box"><strong><?php echo ws_e($nday); ?></strong><span><?php echo ws_e($nmon); ?></span></div>
                        <div style="min-width:0;flex:1;">
                            <a href="notice_view.php?id=<?php echo (int) $n['id']; ?>" style="font-weight:700;color:var(--pub-primary);text-decoration:none;display:block;line-height:1.45;"><?php echo ws_e($n['title']); ?></a>
                            <?php if (!empty($n['branch_short_name'])): ?>
                                <span class="pub-pill" style="margin-top:5px;font-size:11px;"><?php echo ws_e($n['branch_short_name']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; else: ?>
                    <div class="pub-empty"><?php echo t('no_notice_found'); ?></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="pub-card">
                <div class="pub-section-head">
                    <h2><?php echo t('important_links_downloads'); ?></h2>
                    <a href="academics.php#downloads" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
                </div>
                <ul class="std-link-list">
                    <?php if (!empty($site_downloads)): foreach (array_slice($site_downloads, 0, 5) as $dl):
                        $dlHref = !empty($dl['file_path']) ? (string) $dl['file_path'] : erp_safe_url((string) ($dl['external_url'] ?? ''), true);
                        if ($dlHref === '') continue;
                    ?>
                        <li>
                            <a href="<?php echo ws_e($dlHref); ?>" target="_blank" rel="noopener noreferrer">
                                <span><i class="fa-solid fa-file-pdf" style="color:var(--pub-accent-ink);margin-right:7px;" aria-hidden="true"></i><?php echo ws_e($dl['title']); ?></span>
                                <i class="fa-solid fa-download" aria-hidden="true"></i>
                            </a>
                        </li>
                    <?php endforeach; endif; ?>
                    <?php if ($show_edu_links_home && !empty($site_useful_links)): foreach (array_slice($site_useful_links, 0, 4) as $ul):
                        $uHref = erp_safe_url($ul['url'] ?? '', true);
                        if ($uHref === '') continue;
                    ?>
                        <li>
                            <a href="<?php echo ws_e($uHref); ?>" target="_blank" rel="noopener noreferrer">
                                <span><i class="fa-solid fa-link" style="color:var(--pub-accent-ink);margin-right:7px;" aria-hidden="true"></i><?php echo ws_e($ul['title']); ?></span>
                                <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                            </a>
                        </li>
                    <?php endforeach; endif; ?>
                    <?php if (empty($site_downloads) && (!$show_edu_links_home || empty($site_useful_links))): ?>
                        <li><a href="academics.php#downloads"><span><i class="fa-solid fa-book" style="margin-right:7px;" aria-hidden="true"></i><?php echo t('nav_syllabus_downloads'); ?></span><i class="fa-solid fa-angle-right" aria-hidden="true"></i></a></li>
                        <li><a href="academic_result.php"><span><i class="fa-solid fa-square-poll-vertical" style="margin-right:7px;" aria-hidden="true"></i><?php echo t('nav_result_academic'); ?></span><i class="fa-solid fa-angle-right" aria-hidden="true"></i></a></li>
                        <li><a href="result_statistics.php"><span><i class="fa-solid fa-chart-column" style="margin-right:7px;" aria-hidden="true"></i><?php echo t('nav_result_stats'); ?></span><i class="fa-solid fa-angle-right" aria-hidden="true"></i></a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </aside>
    </div>
</section>

<!-- Academic Wings / Programs Cards -->
<?php if ($site_why_choose || $site_facilities): ?>
<section class="std-wrap std-sec" id="academic">
    <div class="pub-section-head">
        <div>
            <h2><?php echo t('academic_wings_heading'); ?></h2>
            <p style="margin:6px 0 0;color:var(--pub-muted);font-size:14px;"><?php echo t('academic_wings_sub'); ?></p>
        </div>
        <a href="academics.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
    </div>
    <div class="pub-grid-3">
        <?php foreach ($site_why_choose as $wc): ?>
            <article class="std-wing-card pub-card-hover">
                <?php if (!empty($wc['image_path'])): ?>
                    <img src="<?php echo ws_e($wc['image_path']); ?>" alt="<?php echo ws_e($wc['title']); ?>" class="std-wing-img">
                <?php endif; ?>
                <div class="std-wing-body">
                    <span class="pub-pill" style="margin-bottom:8px;"><?php echo t('why_choose_us'); ?></span>
                    <h3 style="margin:0 0 8px;font-size:17px;font-weight:800;color:var(--pub-primary);"><?php echo ws_e($wc['title']); ?></h3>
                    <p style="margin:0;font-size:13.5px;color:var(--pub-muted);line-height:1.65;"><?php echo ws_e($wc['description'] ?? ''); ?></p>
                </div>
            </article>
        <?php endforeach; ?>
        <?php foreach (array_slice($site_facilities, 0, max(0, 6 - count($site_why_choose))) as $fac):
            $facTitle = function_exists('wf_text') ? wf_text($fac, 'title', $std_lang) : ($fac['title'] ?? '');
            $facDesc  = function_exists('wf_text') ? wf_text($fac, 'description', $std_lang) : ($fac['description'] ?? '');
            $facImg   = function_exists('wf_image_src') ? wf_image_src($fac['image_path'] ?? '') : ws_e($fac['image_path'] ?? '');
        ?>
            <article class="std-wing-card pub-card-hover">
                <?php if ($facImg !== ''): ?>
                    <img src="<?php echo $facImg; ?>" alt="<?php echo ws_e($facTitle); ?>" class="std-wing-img">
                <?php endif; ?>
                <div class="std-wing-body">
                    <span class="pub-pill" style="margin-bottom:8px;"><?php echo t('nav_facilities'); ?></span>
                    <h3 style="margin:0 0 8px;font-size:17px;font-weight:800;color:var(--pub-primary);"><?php echo ws_e($facTitle); ?></h3>
                    <p style="margin:0;font-size:13.5px;color:var(--pub-muted);line-height:1.65;"><?php echo ws_e($facDesc); ?></p>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- Latest Campus News & Events -->
<?php if ($site_news || ($show_events_home && $site_events)): ?>
<section class="std-wrap std-sec" id="news">
    <div class="pub-grid-2">
        <div class="pub-card">
            <div class="pub-section-head">
                <h2><?php echo t('recent_news'); ?></h2>
                <a href="news.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
            </div>
            <?php if ($site_news): foreach ($site_news as $nw): ?>
                <div class="std-notice-item">
                    <div style="flex:1;min-width:0;">
                        <a href="news.php?id=<?php echo (int) $nw['id']; ?>" style="font-weight:700;color:var(--pub-primary);text-decoration:none;display:block;"><?php echo ws_e($nw['title']); ?></a>
                        <?php if (!empty($nw['short_desc'])): ?>
                            <p style="margin:4px 0 0;font-size:13px;color:var(--pub-muted);line-height:1.55;"><?php echo ws_e(mb_strimwidth((string) $nw['short_desc'], 0, 120, '...')); ?></p>
                        <?php endif; ?>
                        <div style="font-size:12px;color:var(--pub-muted);margin-top:4px;font-weight:600;"><?php echo site_bn_date((string) $nw['news_date']); ?></div>
                    </div>
                </div>
            <?php endforeach; else: ?>
                <div class="pub-empty"><?php echo t('page_news_sub'); ?></div>
            <?php endif; ?>
        </div>

        <?php if ($show_events_home): ?>
        <div class="pub-card">
            <div class="pub-section-head">
                <h2><?php echo t('upcoming_events_heading'); ?></h2>
                <a href="events.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
            </div>
            <?php if ($site_events): foreach ($site_events as $ev): [$eday, $emon] = site_bn_day_month($ev['event_date']); ?>
                <div class="std-notice-item">
                    <div class="std-date-box"><strong><?php echo ws_e($eday); ?></strong><span><?php echo ws_e($emon); ?></span></div>
                    <div style="flex:1;min-width:0;">
                        <a href="events.php?id=<?php echo (int) $ev['id']; ?>" style="font-weight:700;color:var(--pub-primary);text-decoration:none;display:block;"><?php echo ws_e($ev['title']); ?></a>
                        <?php if (!empty($ev['location'])): ?>
                            <div style="font-size:12.5px;color:var(--pub-muted);margin-top:3px;"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> <?php echo ws_e($ev['location']); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; else: ?>
                <div class="pub-empty"><?php echo t('no_events_found'); ?></div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<!-- Public Teachers Preview (Privacy-Enforced) -->
<?php if ($show_teachers_home): ?>
<section class="std-wrap std-sec" id="teachers">
    <div class="pub-section-head">
        <h2><?php echo t('page_teachers_title'); ?></h2>
        <a href="teachers.php" id="tdSeeAll" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
    </div>
    <?php
    $std_td_opts = td_options_from_ws($ws, $site_teachers, ['limit' => 8]);
    echo td_filters($std_td_opts);
    echo td_grids($site_teachers, $std_td_opts);
    ?>
</section>
<?php endif; ?>

<!-- Campus Gallery Strip -->
<?php if ($show_gallery_home && $site_gallery): ?>
<section class="std-wrap std-sec" id="gallery">
    <div class="pub-section-head">
        <h2><?php echo t('campus_gallery_heading'); ?></h2>
        <a href="gallery.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
    </div>
    <div class="pub-grid-4">
        <?php foreach (array_slice($site_gallery, 0, 4) as $g): ?>
            <a href="gallery.php" class="std-gallery-card">
                <img src="<?php echo ws_e($g['image_path']); ?>" alt="<?php echo ws_e($g['caption'] ?? ''); ?>">
                <div class="std-gallery-cap"><?php echo ws_e($g['caption'] ?: t('photo_gallery')); ?></div>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<script>
(function(){
    var slides = document.querySelectorAll('#stdHeroSlider .std-slide');
    var dots = document.querySelectorAll('#stdHeroDots .std-dot');
    if (slides.length > 1) {
        var cur = 0;
        function go(i) {
            slides[cur].classList.remove('active');
            if (dots[cur]) dots[cur].classList.remove('active');
            cur = (i + slides.length) % slides.length;
            slides[cur].classList.add('active');
            if (dots[cur]) dots[cur].classList.add('active');
        }
        dots.forEach(function(d){ d.addEventListener('click', function(){ go(parseInt(d.getAttribute('data-slide'), 10)); }); });
        setInterval(function(){ go(cur + 1); }, 5500);
    }
})();
</script>
