<?php
/**
 * templates/home_international.php
 * -----------------------------------------------------------
 * "International" — Global & IB Editorial Campus
 * Inspired by ISD Dhaka, UWCSEA, Tanglin Trust, Eton, Exeter, and Dulwich College.
 */
$intl_lang = function_exists('current_lang') ? current_lang() : 'en';
$intl_admission_on = function_exists('sp_module_enabled') ? sp_module_enabled('admission') : true;

if (!function_exists('intl_video_embed')) {
    function intl_video_embed(string $url, string $type): string
    {
        $url = trim($url);
        if ($type === 'youtube') {
            if (preg_match('~youtu\.be/([A-Za-z0-9_-]+)~', $url, $m)
                || preg_match('~[?&]v=([A-Za-z0-9_-]+)~', $url, $m)
                || preg_match('~youtube\.com/embed/([A-Za-z0-9_-]+)~', $url, $m)) {
                return 'https://www.youtube.com/embed/' . $m[1];
            }
        } elseif ($type === 'vimeo') {
            if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
                return 'https://player.vimeo.com/video/' . $m[1];
            }
        }
        return '';
    }
}

$intl_vision = '';
if (!empty($site_about_content[0]['content'])) {
    $intl_vision = mb_strimwidth(strip_tags((string) $site_about_content[0]['content']), 0, 320, '...');
} elseif (!empty($inst['short_description'])) {
    $intl_vision = (string) $inst['short_description'];
} else {
    $intl_vision = t('vision_default_text');
}
$intl_mission = !empty($site_about_content[1]['content'])
    ? mb_strimwidth(strip_tags((string) $site_about_content[1]['content']), 0, 260, '...')
    : t('mission_default_text');
?>
<style>
    .intl-hero {
        position: relative;
        min-height: 540px;
        background: var(--pub-hero-bg);
        overflow: hidden;
        display: flex;
        align-items: center;
    }
    .intl-slide {
        position: absolute;
        inset: 0;
        opacity: 0;
        transition: opacity 0.8s ease;
        display: flex;
        align-items: center;
        pointer-events: none;
    }
    .intl-slide.active {
        opacity: 1;
        z-index: 2;
        pointer-events: auto;
    }
    .intl-slide img {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .intl-slide-scrim {
        position: absolute;
        inset: 0;
        background: linear-gradient(120deg, rgba(2, 6, 23, 0.88) 0%, rgba(15, 23, 42, 0.62) 55%, rgba(15, 23, 42, 0.32) 100%);
    }
    .intl-hero-inner {
        position: relative;
        z-index: 2;
        max-width: 1200px;
        width: 100%;
        margin: 0 auto;
        padding: 64px 24px;
        color: #ffffff;
    }
    .intl-kicker {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 1.4px;
        text-transform: uppercase;
        padding: 7px 14px;
        border-radius: 999px;
        background: var(--pub-accent);
        color: var(--pub-on-accent);
        margin-bottom: 18px;
    }
    .intl-hero-inner h2 {
        font-size: clamp(30px, 4.4vw, 52px);
        font-weight: 800;
        line-height: 1.14;
        letter-spacing: -0.5px;
        max-width: 780px;
        margin: 0 0 16px;
        color: #ffffff;
    }
    .intl-hero-inner p {
        font-size: 17px;
        line-height: 1.7;
        color: rgba(255, 255, 255, 0.9);
        max-width: 640px;
        margin: 0 0 28px;
    }
    .intl-hero-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 14px;
    }
    .intl-btn-light-outline {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 11px 22px;
        border-radius: 8px;
        border: 1.5px solid rgba(255, 255, 255, 0.65);
        color: #ffffff;
        background: rgba(255, 255, 255, 0.1);
        font-size: 14px;
        font-weight: 700;
        text-decoration: none;
    }
    .intl-btn-light-outline:hover {
        background: rgba(255, 255, 255, 0.22);
        color: #ffffff;
    }
    .intl-dots {
        position: absolute;
        bottom: 22px;
        left: 50%;
        transform: translateX(-50%);
        z-index: 4;
        display: flex;
        gap: 8px;
    }
    .intl-dot {
        width: 10px;
        height: 10px;
        border-radius: 999px;
        border: 0;
        background: rgba(255, 255, 255, 0.45);
        cursor: pointer;
        padding: 0;
    }
    .intl-dot.active {
        width: 30px;
        background: var(--pub-accent);
    }

    .intl-wrap {
        max-width: 1200px;
        margin: 0 auto;
        padding: 0 20px;
    }
    .intl-sec {
        padding-top: 52px;
    }

    .intl-vision-band {
        background: #ffffff;
        border-bottom: 1px solid var(--pub-border);
        padding: 48px 20px;
    }
    .intl-vision-grid {
        max-width: 1200px;
        margin: 0 auto;
        display: grid;
        grid-template-columns: 1.2fr 1fr;
        gap: 32px;
        align-items: center;
    }
    .intl-impact-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
    }
    .intl-impact-box {
        background: var(--pub-surface);
        border: 1px solid var(--pub-border);
        border-radius: 14px;
        padding: 20px;
    }
    .intl-impact-val {
        font-size: clamp(26px, 3vw, 34px);
        font-weight: 800;
        color: var(--pub-primary);
        line-height: 1.1;
    }
    .intl-impact-lbl {
        font-size: 13px;
        font-weight: 700;
        color: var(--pub-muted);
        margin-top: 6px;
    }

    .intl-pillar-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 20px;
    }
    .intl-pillar {
        background: #ffffff;
        border: 1px solid var(--pub-border);
        border-top: 4px solid var(--pub-accent);
        border-radius: 14px;
        padding: 22px;
        box-shadow: var(--pub-shadow);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .intl-pillar-num {
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 1px;
        color: var(--pub-accent-ink);
        margin-bottom: 10px;
    }
    .intl-pillar img {
        width: 100%;
        height: 128px;
        object-fit: cover;
        border-radius: 10px;
        margin-bottom: 14px;
    }

    .intl-story-grid {
        display: grid;
        grid-template-columns: 1.15fr 0.85fr;
        gap: 24px;
        align-items: stretch;
    }
    .intl-video-frame {
        position: relative;
        padding-top: 56.25%;
        background: #0f172a;
        border-radius: 12px;
        overflow: hidden;
    }
    .intl-video-frame iframe {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        border: 0;
    }
    .intl-quote-card {
        background: var(--pub-primary);
        color: #ffffff;
        border-radius: 16px;
        padding: 28px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .intl-quote-mark {
        font-size: 38px;
        line-height: 1;
        color: var(--pub-accent);
        margin-bottom: 10px;
    }

    .intl-cta-banner {
        background: var(--pub-hero-bg);
        color: #ffffff;
        border-radius: 18px;
        padding: 36px 32px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 24px;
        flex-wrap: wrap;
        box-shadow: var(--pub-shadow);
    }

    .intl-timeline-item {
        display: flex;
        gap: 14px;
        padding: 14px 0;
        border-bottom: 1px solid var(--pub-border);
    }
    .intl-timeline-item:last-child {
        border-bottom: none;
    }
    .intl-tl-date {
        min-width: 60px;
        padding: 8px 6px;
        border-radius: 10px;
        background: var(--pub-primary);
        color: #ffffff;
        text-align: center;
        flex-shrink: 0;
    }
    .intl-tl-date strong {
        display: block;
        font-size: 18px;
        line-height: 1.1;
    }
    .intl-tl-date span {
        font-size: 11px;
        opacity: 0.9;
    }

    .intl-photo-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }
    .intl-photo-tile {
        display: block;
        border-radius: 12px;
        overflow: hidden;
        position: relative;
        height: 160px;
        border: 1px solid var(--pub-border);
    }
    .intl-photo-tile img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .intl-photo-tile span {
        position: absolute;
        left: 0;
        right: 0;
        bottom: 0;
        padding: 8px 10px;
        font-size: 12px;
        font-weight: 700;
        color: #ffffff;
        background: linear-gradient(transparent, rgba(2, 6, 23, 0.84));
    }

    @media (max-width: 992px) {
        .intl-vision-grid,
        .intl-story-grid {
            grid-template-columns: 1fr;
        }
        .intl-pillar-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 640px) {
        .intl-hero {
            min-height: 430px;
        }
        .intl-hero-inner {
            padding: 40px 16px;
        }
        .intl-wrap {
            padding: 0 14px;
        }
        .intl-pillar-grid,
        .intl-impact-grid,
        .intl-photo-grid {
            grid-template-columns: 1fr;
        }
        .intl-cta-banner {
            padding: 26px 20px;
        }
    }
</style>

<!-- Full-Bleed Editorial Hero -->
<section class="intl-hero" id="intlHeroSlider">
    <?php if ($site_sliders): foreach ($site_sliders as $idx => $s):
        $sBtnLink = !empty($s['button_link']) ? erp_safe_url($s['button_link'], true) : '';
        if (!$intl_admission_on && $sBtnLink !== '' && stripos($sBtnLink, 'admission') !== false) {
            $sBtnLink = '';
        }
    ?>
        <div class="intl-slide <?php echo $idx === 0 ? 'active' : ''; ?>">
            <img src="<?php echo ws_e($s['image_path']); ?>" alt="<?php echo ws_e($s['title']); ?>">
            <div class="intl-slide-scrim"></div>
            <div class="intl-hero-inner">
                <span class="intl-kicker"><?php echo ws_e($inst['institute_name'] ?? 'Your School Name'); ?></span>
                <h2><?php echo ws_e($s['title']); ?></h2>
                <?php if (!empty($s['subtitle'])): ?>
                    <p><?php echo ws_e($s['subtitle']); ?></p>
                <?php endif; ?>
                <div class="intl-hero-actions">
                    <?php if ($intl_admission_on): ?>
                        <a href="admission_form.php" class="pub-btn pub-btn-accent"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> <?php echo t('admission_apply_btn'); ?></a>
                    <?php endif; ?>
                    <a href="academics.php" class="intl-btn-light-outline"><?php echo t('explore_academics_btn'); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    <?php if ($sBtnLink !== '' && !empty($s['button_text'])): ?>
                        <a href="<?php echo ws_e($sBtnLink); ?>" class="intl-btn-light-outline"><?php echo ws_e($s['button_text']); ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; else: ?>
        <div class="intl-slide active">
            <div class="intl-slide-scrim"></div>
            <div class="intl-hero-inner">
                <span class="intl-kicker"><?php echo t('eiin_label'); ?> <?php echo ws_e($inst['eiin_no'] ?? '123456'); ?></span>
                <h2><?php echo ws_e($inst['institute_name'] ?? 'Your School Name'); ?></h2>
                <p><?php echo ws_e(!empty($inst['slogan']) ? $inst['slogan'] : t('vision_default_text')); ?></p>
                <div class="intl-hero-actions">
                    <?php if ($intl_admission_on): ?>
                        <a href="admission_form.php" class="pub-btn pub-btn-accent"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> <?php echo t('admission_apply_btn'); ?></a>
                    <?php endif; ?>
                    <a href="academics.php" class="intl-btn-light-outline"><?php echo t('explore_academics_btn'); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <?php if (count($site_sliders) > 1): ?>
        <div class="intl-dots" id="intlHeroDots">
            <?php foreach ($site_sliders as $idx => $s): ?>
                <button type="button" class="intl-dot <?php echo $idx === 0 ? 'active' : ''; ?>" aria-label="Slide <?php echo $idx + 1; ?>" data-slide="<?php echo $idx; ?>"></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if (isset($hdr_breaking_news_position) && $hdr_breaking_news_position === 'below_hero'):
    site_render_breaking_news_bar($hdr_breaking_news ?? []);
endif; ?>

<!-- Vision / Mission + Impact Stats Band -->
<section class="intl-vision-band" id="about">
    <div class="intl-vision-grid">
        <div>
            <span class="pub-pill" style="margin-bottom:12px;"><i class="fa-solid fa-compass" aria-hidden="true"></i> <?php echo t('vision_mission_label'); ?></span>
            <h2 style="font-size:clamp(24px,2.8vw,32px);font-weight:800;color:var(--pub-primary);margin:0 0 14px;line-height:1.25;"><?php echo ws_e($inst['institute_name'] ?? t('about_heading')); ?></h2>
            <p style="font-size:15.5px;line-height:1.8;color:#334155;margin:0 0 12px;"><?php echo nl2br(ws_e($intl_vision)); ?></p>
            <p style="font-size:14.5px;line-height:1.75;color:var(--pub-muted);margin:0 0 20px;"><?php echo nl2br(ws_e($intl_mission)); ?></p>
            <div style="display:flex;gap:12px;flex-wrap:wrap;">
                <a href="about.php" class="pub-btn"><?php echo t('read_more'); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                <a href="why_choose.php" class="pub-btn pub-btn-outline"><?php echo t('why_choose_us'); ?></a>
            </div>
        </div>
        <?php if ($show_count_home): ?>
        <div class="intl-impact-grid">
            <div class="intl-impact-box">
                <div class="intl-impact-val"><?php echo (int) $student_count; ?>+</div>
                <div class="intl-impact-lbl"><?php echo t('students_label'); ?></div>
            </div>
            <div class="intl-impact-box">
                <div class="intl-impact-val"><?php echo (int) $teacher_count; ?>+</div>
                <div class="intl-impact-lbl"><?php echo t('teachers_label'); ?></div>
            </div>
            <div class="intl-impact-box">
                <div class="intl-impact-val"><?php echo $pass_rate_display; ?></div>
                <div class="intl-impact-lbl"><?php echo t('pass_rate_lbl'); ?></div>
            </div>
            <div class="intl-impact-box">
                <div class="intl-impact-val"><?php echo max(1, count($site_branches)); ?></div>
                <div class="intl-impact-lbl"><?php echo t('open_branches_lbl'); ?></div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</section>

<!-- 4-Pillar Academic Excellence / Facilities Showcase -->
<?php
$intl_pillars = [];
foreach ($site_why_choose as $wc) {
    $intl_pillars[] = [
        'title' => (string) ($wc['title'] ?? ''),
        'desc'  => (string) ($wc['description'] ?? ''),
        'img'   => (string) ($wc['image_path'] ?? ''),
        'href'  => 'why_choose.php',
    ];
}
foreach ($site_facilities as $fac) {
    if (count($intl_pillars) >= 4) break;
    $intl_pillars[] = [
        'title' => function_exists('wf_text') ? wf_text($fac, 'title', $intl_lang) : (string) ($fac['title'] ?? ''),
        'desc'  => function_exists('wf_text') ? wf_text($fac, 'description', $intl_lang) : (string) ($fac['description'] ?? ''),
        'img'   => (string) ($fac['image_path'] ?? ''),
        'href'  => 'academics.php',
    ];
}
if ($intl_pillars):
?>
<section class="intl-wrap intl-sec" id="academic">
    <div class="pub-section-head">
        <h2><?php echo t('our_pillars_heading'); ?></h2>
        <a href="academics.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
    </div>
    <div class="intl-pillar-grid">
        <?php foreach (array_slice($intl_pillars, 0, 4) as $pi => $pil): ?>
            <article class="intl-pillar pub-card-hover">
                <div>
                    <div class="intl-pillar-num">0<?php echo $pi + 1; ?> · <?php echo t('nav_academics'); ?></div>
                    <?php if ($pil['img'] !== ''): ?>
                        <img src="<?php echo ws_e($pil['img']); ?>" alt="<?php echo ws_e($pil['title']); ?>">
                    <?php endif; ?>
                    <h3 style="margin:0 0 8px;font-size:17px;font-weight:800;color:var(--pub-primary);"><?php echo ws_e($pil['title']); ?></h3>
                    <p style="margin:0 0 14px;font-size:13.5px;line-height:1.65;color:var(--pub-muted);"><?php echo ws_e($pil['desc']); ?></p>
                </div>
                <a href="<?php echo ws_e($pil['href']); ?>" style="font-size:13px;font-weight:700;color:var(--pub-primary);text-decoration:none;"><?php echo t('read_more'); ?> &rarr;</a>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- Featured Campus Video Story + Principal Quote Split -->
<section class="intl-wrap intl-sec" id="videos">
    <div class="pub-section-head">
        <h2><?php echo t('featured_story_heading'); ?></h2>
        <?php if ($show_video_home && $site_videos): ?>
            <a href="videos.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
        <?php endif; ?>
    </div>
    <div class="intl-story-grid">
        <div class="pub-card">
            <?php
            $featVid = ($show_video_home && !empty($site_videos[0])) ? $site_videos[0] : null;
            $featEmbed = $featVid ? intl_video_embed((string) ($featVid['video_url'] ?? ''), (string) ($featVid['video_type'] ?? '')) : '';
            if ($featVid && $featEmbed !== ''):
            ?>
                <div class="intl-video-frame" style="margin-bottom:16px;">
                    <iframe src="<?php echo ws_e($featEmbed); ?>" title="<?php echo ws_e($featVid['title']); ?>" allowfullscreen loading="lazy"></iframe>
                </div>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
                    <div>
                        <span class="pub-pill" style="margin-bottom:6px;"><?php echo ws_e($featVid['class_name'] ?? t('video_lessons')); ?></span>
                        <h3 style="margin:0;font-size:18px;font-weight:800;color:var(--pub-primary);"><?php echo ws_e($featVid['title']); ?></h3>
                    </div>
                    <a href="videos.php" class="pub-btn"><?php echo t('watch_video_btn'); ?> <i class="fa-solid fa-circle-play" aria-hidden="true"></i></a>
                </div>
            <?php elseif ($featVid): ?>
                <span class="pub-pill" style="margin-bottom:10px;"><?php echo ws_e($featVid['class_name'] ?? t('video_lessons')); ?></span>
                <h3 style="margin:0 0 10px;font-size:20px;font-weight:800;color:var(--pub-primary);"><?php echo ws_e($featVid['title']); ?></h3>
                <p style="font-size:14px;color:var(--pub-muted);margin:0 0 18px;"><?php echo t('page_videos_sub'); ?></p>
                <a href="videos.php" class="pub-btn"><i class="fa-solid fa-circle-play" aria-hidden="true"></i> <?php echo t('watch_video_btn'); ?></a>
            <?php else: ?>
                <span class="pub-pill" style="margin-bottom:12px;"><?php echo t('latest_notices_heading'); ?></span>
                <?php if ($show_notices_home && $site_notices): foreach (array_slice($site_notices, 0, 4) as $n): ?>
                    <div class="intl-timeline-item">
                        <div style="font-size:12.5px;font-weight:700;color:var(--pub-accent-ink);min-width:96px;"><?php echo site_bn_date((string) $n['notice_date']); ?></div>
                        <a href="notice_view.php?id=<?php echo (int) $n['id']; ?>" style="font-weight:700;color:var(--pub-primary);text-decoration:none;"><?php echo ws_e($n['title']); ?></a>
                    </div>
                <?php endforeach; else: ?>
                    <p style="font-size:14.5px;color:var(--pub-muted);line-height:1.75;margin:0;"><?php echo nl2br(ws_e($intl_vision)); ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="intl-quote-card">
            <?php if (!empty($site_messages[0])): $pm = $site_messages[0]; ?>
                <div>
                    <div class="intl-quote-mark"><i class="fa-solid fa-quote-left" aria-hidden="true"></i></div>
                    <p style="font-size:15.5px;line-height:1.8;color:rgba(255,255,255,0.94);margin:0 0 22px;">
                        <?php echo nl2br(ws_e(hm_excerpt($pm['message'], 240))); ?>
                    </p>
                </div>
                <div>
                    <div style="display:flex;align-items:center;gap:14px;margin-bottom:18px;">
                        <?php $intlPmAv = av_resolve_photo($pm, $ws, true); ?>
                        <img src="<?php echo ws_e($intlPmAv['src']); ?>" alt="<?php echo ws_e($pm['name']); ?>" style="width:60px;height:60px;border-radius:50%;object-fit:cover;border:2px solid var(--pub-accent);flex-shrink:0;" onerror="this.onerror=null;this.src='<?php echo ws_e($intlPmAv['fallback']); ?>';">
                        <div>
                            <div style="font-size:16px;font-weight:800;color:#ffffff;"><?php echo ws_e($pm['name']); ?></div>
                            <div style="font-size:13px;color:rgba(255,255,255,0.82);margin-top:2px;"><?php echo ws_e($pm['designation']); ?></div>
                        </div>
                    </div>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        <a href="message_view.php?id=<?php echo (int) $pm['id']; ?>" class="pub-btn pub-btn-accent"><?php echo t('read_more'); ?></a>
                        <a href="messages.php" class="intl-btn-light-outline"><?php echo t('all_messages'); ?></a>
                    </div>
                </div>
            <?php else: ?>
                <div>
                    <div class="intl-quote-mark"><i class="fa-solid fa-quote-left" aria-hidden="true"></i></div>
                    <p style="font-size:16px;line-height:1.8;color:rgba(255,255,255,0.94);margin:0 0 20px;"><?php echo t('principal_default_msg'); ?></p>
                </div>
                <a href="about.php" class="pub-btn pub-btn-accent" style="align-self:flex-start;"><?php echo t('nav_about'); ?></a>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Distinguished Faculty Spotlight (Privacy-Enforced) -->
<?php if ($show_teachers_home): ?>
<section class="intl-wrap intl-sec" id="teachers">
    <div class="pub-section-head">
        <h2><?php echo t('faculty_spotlight_title'); ?></h2>
        <a href="teachers.php" id="tdSeeAll" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
    </div>
    <?php
    $intl_td_opts = td_options_from_ws($ws, $site_teachers, ['limit' => 8]);
    echo td_filters($intl_td_opts);
    echo td_grids($site_teachers, $intl_td_opts);
    ?>
</section>
<?php endif; ?>

<!-- Admissions & Prospectus CTA -->
<section class="intl-wrap intl-sec">
    <div class="intl-cta-banner">
        <div style="max-width:680px;">
            <?php if ($intl_admission_on): ?>
                <span class="intl-kicker" style="margin-bottom:10px;"><?php echo t('admissions_open_badge'); ?></span>
            <?php endif; ?>
            <h2 style="margin:0 0 8px;font-size:clamp(22px,2.8vw,30px);font-weight:800;color:#ffffff;"><?php echo t('admissions_cta_title'); ?></h2>
            <p style="margin:0;font-size:15px;line-height:1.65;color:rgba(255,255,255,0.9);"><?php echo t('admissions_cta_desc'); ?></p>
        </div>
        <div style="display:flex;gap:12px;flex-wrap:wrap;">
            <?php if ($intl_admission_on): ?>
                <a href="admission_form.php" class="pub-btn pub-btn-accent"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> <?php echo t('admission_apply_btn'); ?></a>
            <?php endif; ?>
            <a href="academics.php#downloads" class="intl-btn-light-outline"><i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i> <?php echo t('download_prospectus_btn'); ?></a>
        </div>
    </div>
</section>

<!-- Events Timeline & Photo Gallery Grid -->
<?php if (($show_events_home && $site_events) || ($show_gallery_home && $site_gallery) || ($show_notices_home && $site_notices)): ?>
<section class="intl-wrap intl-sec" id="gallery">
    <div class="pub-grid-2">
        <?php if ($show_events_home || $show_notices_home): ?>
        <div class="pub-card">
            <div class="pub-section-head">
                <h2><?php echo $site_events && $show_events_home ? t('upcoming_events_heading') : t('latest_notices_heading'); ?></h2>
                <a href="<?php echo $site_events && $show_events_home ? 'events.php' : 'notices.php'; ?>" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
            </div>
            <?php if ($show_events_home && $site_events): foreach ($site_events as $ev): [$eday, $emon] = site_bn_day_month($ev['event_date']); ?>
                <div class="intl-timeline-item">
                    <div class="intl-tl-date"><strong><?php echo ws_e($eday); ?></strong><span><?php echo ws_e($emon); ?></span></div>
                    <div style="min-width:0;flex:1;">
                        <a href="events.php?id=<?php echo (int) $ev['id']; ?>" style="font-weight:700;color:var(--pub-primary);text-decoration:none;display:block;"><?php echo ws_e($ev['title']); ?></a>
                        <?php if (!empty($ev['location'])): ?>
                            <div style="font-size:12.5px;color:var(--pub-muted);margin-top:3px;"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> <?php echo ws_e($ev['location']); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; elseif ($show_notices_home && $site_notices): foreach (array_slice($site_notices, 0, 4) as $n): [$nday, $nmon] = site_bn_day_month($n['notice_date']); ?>
                <div class="intl-timeline-item">
                    <div class="intl-tl-date"><strong><?php echo ws_e($nday); ?></strong><span><?php echo ws_e($nmon); ?></span></div>
                    <div style="min-width:0;flex:1;">
                        <a href="notice_view.php?id=<?php echo (int) $n['id']; ?>" style="font-weight:700;color:var(--pub-primary);text-decoration:none;display:block;"><?php echo ws_e($n['title']); ?></a>
                    </div>
                </div>
            <?php endforeach; else: ?>
                <div class="pub-empty"><?php echo t('no_events_found'); ?></div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($show_gallery_home && $site_gallery): ?>
        <div class="pub-card">
            <div class="pub-section-head">
                <h2><?php echo t('page_gallery_title'); ?></h2>
                <a href="gallery.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
            </div>
            <div class="intl-photo-grid">
                <?php foreach (array_slice($site_gallery, 0, 4) as $g): ?>
                    <a href="gallery.php" class="intl-photo-tile">
                        <img src="<?php echo ws_e($g['image_path']); ?>" alt="<?php echo ws_e($g['caption'] ?? ''); ?>">
                        <span><?php echo ws_e($g['caption'] ?: t('photo_gallery')); ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<script>
(function(){
    var slides = document.querySelectorAll('#intlHeroSlider .intl-slide');
    var dots = document.querySelectorAll('#intlHeroDots .intl-dot');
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
        setInterval(function(){ go(cur + 1); }, 6000);
    }
})();
</script>
