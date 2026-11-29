<?php
/**
 * templates/home_vibrant.php
 * -----------------------------------------------------------
 * "Vibrant" — Dynamic Modern Bento Campus
 * Inspired by Geelong Grammar, DPS STS Dhaka, and Scholastica.
 */
require_once __DIR__ . '/../config/csrf.php';
$vib_lang = function_exists('current_lang') ? current_lang() : 'en';
$vib_admission_on = function_exists('sp_module_enabled') ? sp_module_enabled('admission') : true;
$vib_founded = trim((string) ($ws['founded_year'] ?? ''));
?>
<style>
    .vib-wrap {
        max-width: 1220px;
        margin: 0 auto;
        padding: 24px 20px 0;
    }
    .vib-bento-hero {
        display: grid;
        grid-template-columns: 1.55fr 1fr;
        gap: 18px;
        align-items: stretch;
    }
    .vib-hero-card {
        position: relative;
        min-height: 410px;
        border-radius: 22px;
        overflow: hidden;
        background: var(--pub-hero-bg);
        box-shadow: 0 14px 36px rgba(15, 23, 42, 0.12);
    }
    .vib-slide {
        position: absolute;
        inset: 0;
        opacity: 0;
        transition: opacity 0.6s ease;
        display: flex;
        align-items: flex-end;
        pointer-events: none;
    }
    .vib-slide.active {
        opacity: 1;
        z-index: 2;
        pointer-events: auto;
    }
    .vib-slide img {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .vib-slide-scrim {
        position: absolute;
        inset: 0;
        background: linear-gradient(180deg, rgba(15, 23, 42, 0.18) 0%, rgba(15, 23, 42, 0.88) 100%);
    }
    .vib-slide-body {
        position: relative;
        z-index: 2;
        padding: 30px;
        color: #ffffff;
        width: 100%;
    }
    .vib-slide-body h2 {
        margin: 0 0 10px;
        font-size: clamp(24px, 3vw, 36px);
        font-weight: 800;
        line-height: 1.2;
        color: #ffffff;
    }
    .vib-slide-body p {
        margin: 0 0 18px;
        font-size: 15px;
        line-height: 1.6;
        color: rgba(255, 255, 255, 0.92);
        max-width: 580px;
    }
    .vib-dots {
        position: absolute;
        top: 18px;
        right: 18px;
        z-index: 4;
        display: flex;
        gap: 6px;
    }
    .vib-dot {
        width: 10px;
        height: 10px;
        border-radius: 999px;
        border: 0;
        background: rgba(255, 255, 255, 0.45);
        cursor: pointer;
        padding: 0;
    }
    .vib-dot.active {
        width: 26px;
        background: var(--pub-accent);
    }

    .vib-side-bento {
        display: grid;
        grid-template-rows: auto 1fr auto;
        gap: 16px;
        min-width: 0;
    }
    .vib-status-card {
        background: var(--pub-primary);
        color: #ffffff;
        border-radius: 20px;
        padding: 20px 22px;
        box-shadow: var(--pub-shadow);
    }
    .vib-notice-bento {
        background: #ffffff;
        border: 1px solid var(--pub-border);
        border-radius: 20px;
        padding: 18px 20px;
        box-shadow: var(--pub-shadow);
    }
    .vib-pill-row {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }
    .vib-stat-pill {
        background: var(--pub-surface);
        border: 1px solid var(--pub-border);
        border-radius: 16px;
        padding: 14px 16px;
        text-align: center;
    }
    .vib-stat-pill strong {
        display: block;
        font-size: 22px;
        font-weight: 800;
        color: var(--pub-primary);
        line-height: 1.15;
    }
    .vib-stat-pill span {
        display: block;
        font-size: 12px;
        font-weight: 700;
        color: var(--pub-muted);
        margin-top: 4px;
    }

    .vib-sec {
        max-width: 1220px;
        margin: 0 auto;
        padding: 40px 20px 0;
    }
    .vib-kpi-strip {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
    }
    .vib-kpi-tile {
        background: #ffffff;
        border: 1px solid var(--pub-border);
        border-radius: 18px;
        padding: 20px;
        display: flex;
        align-items: center;
        gap: 14px;
        box-shadow: var(--pub-shadow);
    }
    .vib-kpi-ico {
        width: 48px;
        height: 48px;
        border-radius: 14px;
        background: var(--pub-surface);
        color: var(--pub-primary);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        flex-shrink: 0;
    }

    .vib-bento-features {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
    }
    .vib-feature-card {
        background: #ffffff;
        border: 1px solid var(--pub-border);
        border-radius: 20px;
        padding: 22px;
        box-shadow: var(--pub-shadow);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .vib-feature-card img {
        width: 100%;
        height: 145px;
        object-fit: cover;
        border-radius: 14px;
        margin-bottom: 14px;
    }

    .vib-gallery-bento {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
    }
    .vib-gal-item {
        display: block;
        border-radius: 18px;
        overflow: hidden;
        position: relative;
        height: 200px;
        border: 1px solid var(--pub-border);
        box-shadow: var(--pub-shadow);
    }
    .vib-gal-item.is-wide {
        grid-column: span 2;
    }
    .vib-gal-item img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .vib-gal-item span {
        position: absolute;
        left: 0;
        right: 0;
        bottom: 0;
        padding: 10px 14px;
        font-size: 13px;
        font-weight: 700;
        color: #ffffff;
        background: linear-gradient(transparent, rgba(15, 23, 42, 0.85));
    }

    .vib-inquiry-bento {
        background: var(--pub-hero-bg);
        color: #ffffff;
        border-radius: 24px;
        padding: 34px;
        display: grid;
        grid-template-columns: 1fr 1.1fr;
        gap: 28px;
        align-items: center;
        box-shadow: var(--pub-shadow);
    }
    .vib-inquiry-form {
        background: #ffffff;
        color: var(--pub-text);
        border-radius: 18px;
        padding: 22px;
        display: grid;
        gap: 12px;
    }

    @media (max-width: 992px) {
        .vib-bento-hero,
        .vib-inquiry-bento {
            grid-template-columns: 1fr;
        }
        .vib-kpi-strip {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .vib-bento-features {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .vib-gallery-bento {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .vib-gal-item.is-wide {
            grid-column: span 1;
        }
    }
    @media (max-width: 640px) {
        .vib-wrap,
        .vib-sec {
            padding-left: 14px;
            padding-right: 14px;
        }
        .vib-hero-card {
            min-height: 330px;
        }
        .vib-slide-body {
            padding: 20px;
        }
        .vib-kpi-strip,
        .vib-bento-features,
        .vib-gallery-bento,
        .vib-pill-row {
            grid-template-columns: 1fr;
        }
        .vib-inquiry-bento {
            padding: 22px 16px;
        }
    }
</style>

<!-- Rounded Bento Hero Grid -->
<section class="vib-wrap">
    <div class="vib-bento-hero">
        <div class="vib-hero-card" id="vibHeroSlider">
            <?php if ($site_sliders): foreach ($site_sliders as $idx => $s):
                $sBtnLink = !empty($s['button_link']) ? erp_safe_url($s['button_link'], true) : '';
            if (!$vib_admission_on && $sBtnLink !== '' && stripos($sBtnLink, 'admission') !== false) {
                $sBtnLink = '';
            }
            ?>
                <div class="vib-slide <?php echo $idx === 0 ? 'active' : ''; ?>">
                    <img src="<?php echo ws_e($s['image_path']); ?>" alt="<?php echo ws_e($s['title']); ?>">
                    <div class="vib-slide-scrim"></div>
                    <div class="vib-slide-body">
                        <span class="pub-pill" style="margin-bottom:10px;"><?php echo ws_e($inst['institute_name'] ?? 'Your School Name'); ?></span>
                        <h2><?php echo ws_e($s['title']); ?></h2>
                        <?php if (!empty($s['subtitle'])): ?>
                            <p><?php echo ws_e($s['subtitle']); ?></p>
                        <?php endif; ?>
                        <div style="display:flex;gap:10px;flex-wrap:wrap;">
                            <?php if ($vib_admission_on): ?>
                                <a href="admission_form.php" class="pub-btn pub-btn-accent"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> <?php echo t('admission_apply_btn'); ?></a>
                            <?php endif; ?>
                            <?php if ($sBtnLink !== '' && !empty($s['button_text'])): ?>
                                <a href="<?php echo ws_e($sBtnLink); ?>" class="pub-btn"><?php echo ws_e($s['button_text']); ?></a>
                            <?php else: ?>
                                <a href="academics.php" class="pub-btn"><?php echo t('explore_academics_btn'); ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; else: ?>
                <div class="vib-slide active">
                    <div class="vib-slide-scrim"></div>
                    <div class="vib-slide-body">
                        <span class="pub-pill" style="margin-bottom:10px;"><?php echo t('eiin_label'); ?>: <?php echo ws_e($inst['eiin_no'] ?? '123456'); ?></span>
                        <h2><?php echo ws_e($inst['institute_name'] ?? 'Your School Name'); ?></h2>
                        <p><?php echo ws_e(!empty($inst['slogan']) ? $inst['slogan'] : t('about_default_text')); ?></p>
                        <div style="display:flex;gap:10px;flex-wrap:wrap;">
                            <?php if ($vib_admission_on): ?>
                                <a href="admission_form.php" class="pub-btn pub-btn-accent"><?php echo t('admission_apply_btn'); ?></a>
                            <?php endif; ?>
                            <a href="academics.php" class="pub-btn"><?php echo t('explore_academics_btn'); ?></a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (count($site_sliders) > 1): ?>
                <div class="vib-dots" id="vibHeroDots">
                    <?php foreach ($site_sliders as $idx => $s): ?>
                        <button type="button" class="vib-dot <?php echo $idx === 0 ? 'active' : ''; ?>" aria-label="Slide <?php echo $idx + 1; ?>" data-slide="<?php echo $idx; ?>"></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="vib-side-bento">
            <!-- Live Admission / Academic Status Bento Card -->
            <div class="vib-status-card">
                <?php if ($vib_admission_on): ?>
                    <span style="display:inline-block;padding:4px 11px;border-radius:999px;background:var(--pub-accent);color:var(--pub-on-accent);font-size:11.5px;font-weight:800;margin-bottom:8px;"><?php echo t('admissions_open_badge'); ?></span>
                    <h3 style="margin:0 0 6px;font-size:18px;font-weight:800;color:#ffffff;"><?php echo t('admission_apply_btn'); ?></h3>
                    <p style="margin:0 0 12px;font-size:13px;color:rgba(255,255,255,0.88);line-height:1.5;"><?php echo t('admissions_cta_desc'); ?></p>
                    <a href="admission_form.php" class="pub-btn pub-btn-accent" style="width:100%;"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> <?php echo t('admission_apply_btn'); ?></a>
                <?php else: ?>
                    <span style="display:inline-block;padding:4px 11px;border-radius:999px;background:var(--pub-accent);color:var(--pub-on-accent);font-size:11.5px;font-weight:800;margin-bottom:8px;"><?php echo t('nav_academics'); ?></span>
                    <h3 style="margin:0 0 6px;font-size:18px;font-weight:800;color:#ffffff;"><?php echo t('page_academics_title'); ?></h3>
                    <p style="margin:0 0 12px;font-size:13px;color:rgba(255,255,255,0.88);line-height:1.5;"><?php echo t('page_academics_sub'); ?></p>
                    <a href="academic_result.php" class="pub-btn pub-btn-accent" style="width:100%;"><i class="fa-solid fa-square-poll-vertical" aria-hidden="true"></i> <?php echo t('exam_results_btn'); ?></a>
                <?php endif; ?>
            </div>

            <!-- Quick Notice Bento Card -->
            <?php if ($show_notices_home): ?>
            <div class="vib-notice-bento">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
                    <strong style="font-size:15px;color:var(--pub-primary);"><i class="fa-solid fa-bullhorn" style="color:var(--pub-accent-ink);margin-right:6px;" aria-hidden="true"></i><?php echo t('latest_notices_heading'); ?></strong>
                    <a href="notices.php" style="font-size:12.5px;font-weight:700;color:var(--pub-primary);text-decoration:none;"><?php echo t('view_all'); ?> &rarr;</a>
                </div>
                <?php if ($site_notices): foreach (array_slice($site_notices, 0, 3) as $n): ?>
                    <div style="padding:7px 0;border-bottom:1px solid #f1f5f9;">
                        <a href="notice_view.php?id=<?php echo (int) $n['id']; ?>" style="font-size:13px;font-weight:700;color:var(--pub-primary);text-decoration:none;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo ws_e($n['title']); ?></a>
                    </div>
                <?php endforeach; else: ?>
                    <div style="font-size:13px;color:var(--pub-muted);"><?php echo t('no_notice_found'); ?></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Stat Pills -->
            <?php if ($show_count_home): ?>
            <div class="vib-pill-row">
                <div class="vib-stat-pill">
                    <strong><?php echo (int) $student_count; ?>+</strong>
                    <span><?php echo t('students_label'); ?></span>
                </div>
                <div class="vib-stat-pill">
                    <strong><?php echo $pass_rate_display; ?></strong>
                    <span><?php echo t('pass_rate_lbl'); ?></span>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if (isset($hdr_breaking_news_position) && $hdr_breaking_news_position === 'below_hero'):
    site_render_breaking_news_bar($hdr_breaking_news ?? []);
endif; ?>

<!-- Dynamic Stats Strip -->
<?php if ($show_count_home): ?>
<section class="vib-sec">
    <div class="vib-kpi-strip">
        <div class="vib-kpi-tile">
            <div class="vib-kpi-ico"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i></div>
            <div><strong style="font-size:22px;color:var(--pub-primary);display:block;"><?php echo (int) $student_count; ?>+</strong><span style="font-size:13px;color:var(--pub-muted);font-weight:700;"><?php echo t('students_label'); ?></span></div>
        </div>
        <div class="vib-kpi-tile">
            <div class="vib-kpi-ico"><i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i></div>
            <div><strong style="font-size:22px;color:var(--pub-primary);display:block;"><?php echo (int) $teacher_count; ?>+</strong><span style="font-size:13px;color:var(--pub-muted);font-weight:700;"><?php echo t('teachers_label'); ?></span></div>
        </div>
        <div class="vib-kpi-tile">
            <div class="vib-kpi-ico"><i class="fa-solid fa-award" aria-hidden="true"></i></div>
            <div><strong style="font-size:22px;color:var(--pub-primary);display:block;"><?php echo $pass_rate_display; ?></strong><span style="font-size:13px;color:var(--pub-muted);font-weight:700;"><?php echo t('pass_rate_lbl'); ?></span></div>
        </div>
        <div class="vib-kpi-tile">
            <div class="vib-kpi-ico"><i class="fa-solid fa-building-columns" aria-hidden="true"></i></div>
            <div><strong style="font-size:22px;color:var(--pub-primary);display:block;"><?php echo $vib_founded !== '' ? ws_e($vib_founded) : max(1, count($site_branches)); ?></strong><span style="font-size:13px;color:var(--pub-muted);font-weight:700;"><?php echo $vib_founded !== '' ? t('founded_lbl') : t('open_branches_lbl'); ?></span></div>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Why Choose & Facilities Bento Cards -->
<?php if ($site_why_choose || $site_facilities): ?>
<section class="vib-sec" id="academic">
    <div class="pub-section-head">
        <h2><?php echo t('academic_wings_heading'); ?></h2>
        <a href="academics.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
    </div>
    <div class="vib-bento-features">
        <?php foreach ($site_why_choose as $wc): ?>
            <article class="vib-feature-card pub-card-hover">
                <div>
                    <?php if (!empty($wc['image_path'])): ?><img src="<?php echo ws_e($wc['image_path']); ?>" alt="<?php echo ws_e($wc['title']); ?>"><?php endif; ?>
                    <span class="pub-pill" style="margin-bottom:8px;"><?php echo t('why_choose_us'); ?></span>
                    <h3 style="margin:0 0 8px;font-size:17px;font-weight:800;color:var(--pub-primary);"><?php echo ws_e($wc['title']); ?></h3>
                    <p style="margin:0;font-size:13.5px;color:var(--pub-muted);line-height:1.65;"><?php echo ws_e($wc['description'] ?? ''); ?></p>
                </div>
            </article>
        <?php endforeach; ?>
        <?php foreach (array_slice($site_facilities, 0, max(0, 6 - count($site_why_choose))) as $fac):
            $ft = function_exists('wf_text') ? wf_text($fac, 'title', $vib_lang) : ($fac['title'] ?? '');
            $fd = function_exists('wf_text') ? wf_text($fac, 'description', $vib_lang) : ($fac['description'] ?? '');
            $fi = function_exists('wf_image_src') ? wf_image_src($fac['image_path'] ?? '') : ws_e($fac['image_path'] ?? '');
        ?>
            <article class="vib-feature-card pub-card-hover">
                <div>
                    <?php if ($fi !== ''): ?><img src="<?php echo $fi; ?>" alt="<?php echo ws_e($ft); ?>"><?php endif; ?>
                    <span class="pub-pill" style="margin-bottom:8px;"><?php echo t('nav_facilities'); ?></span>
                    <h3 style="margin:0 0 8px;font-size:17px;font-weight:800;color:var(--pub-primary);"><?php echo ws_e($ft); ?></h3>
                    <p style="margin:0;font-size:13.5px;color:var(--pub-muted);line-height:1.65;"><?php echo ws_e($fd); ?></p>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- Events & Videos Showcase + Leadership Messages -->
<section class="vib-sec" id="videos">
    <div class="pub-grid-2" style="align-items:start;">
        <?php if ($show_events_home || ($show_video_home && $site_videos)): ?>
        <div class="pub-card" style="border-radius:20px;">
            <div class="pub-section-head">
                <h2><?php echo ($show_video_home && $site_videos) ? t('page_videos_title') : t('upcoming_events_heading'); ?></h2>
                <a href="<?php echo ($show_video_home && $site_videos) ? 'videos.php' : 'events.php'; ?>" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
            </div>
            <?php if ($show_video_home && $site_videos): ?>
                <div style="display:grid;gap:12px;margin-bottom:18px;">
                    <?php foreach (array_slice($site_videos, 0, 3) as $vid): ?>
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 14px;border-radius:12px;background:#f8fafc;border:1px solid var(--pub-border);">
                            <div style="min-width:0;">
                                <span class="pub-pill" style="margin-bottom:4px;font-size:11px;"><?php echo ws_e($vid['class_name'] ?? t('video_lessons')); ?></span>
                                <div style="font-size:14.5px;font-weight:800;color:var(--pub-primary);"><?php echo ws_e($vid['title']); ?></div>
                            </div>
                            <a href="videos.php" class="pub-btn" style="padding:7px 12px;font-size:12px;flex-shrink:0;"><i class="fa-solid fa-play" aria-hidden="true"></i></a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($show_events_home && $site_events): ?>
                <div style="display:grid;gap:10px;">
                    <?php foreach (array_slice($site_events, 0, 3) as $ev): [$eday, $emon] = site_bn_day_month($ev['event_date']); ?>
                        <div style="display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid #f1f5f9;">
                            <div style="min-width:50px;padding:6px;border-radius:10px;background:var(--pub-surface);color:var(--pub-primary);text-align:center;font-weight:800;">
                                <div style="font-size:16px;line-height:1.1;"><?php echo ws_e($eday); ?></div>
                                <div style="font-size:10.5px;color:var(--pub-muted);"><?php echo ws_e($emon); ?></div>
                            </div>
                            <a href="events.php?id=<?php echo (int) $ev['id']; ?>" style="font-weight:700;color:var(--pub-primary);text-decoration:none;"><?php echo ws_e($ev['title']); ?></a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="pub-card" style="border-radius:20px;" id="about">
            <div class="pub-section-head">
                <h2><?php echo t('nav_messages'); ?></h2>
                <a href="messages.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('all_messages'); ?></a>
            </div>
            <?php if ($site_messages): foreach (array_slice($site_messages, 0, 2) as $hm): ?>
                <div style="display:flex;gap:14px;align-items:flex-start;padding:12px 0;border-bottom:1px solid #f1f5f9;">
                    <?php $vibMsgAv = av_resolve_photo($hm, $ws, true); ?>
                    <img src="<?php echo ws_e($vibMsgAv['src']); ?>" alt="<?php echo ws_e($hm['name']); ?>" style="width:60px;height:68px;border-radius:14px;object-fit:cover;border:2px solid var(--pub-accent);flex-shrink:0;" onerror="this.onerror=null;this.src='<?php echo ws_e($vibMsgAv['fallback']); ?>';">
                    <div style="min-width:0;">
                        <div style="font-size:15.5px;font-weight:800;color:var(--pub-primary);"><?php echo ws_e($hm['name']); ?></div>
                        <div style="font-size:12.5px;font-weight:700;color:var(--pub-accent-ink);margin-bottom:5px;"><?php echo ws_e($hm['designation']); ?></div>
                        <p style="margin:0 0 6px;font-size:13.5px;color:var(--pub-muted);line-height:1.6;"><?php echo nl2br(ws_e(hm_excerpt($hm['message'], 145))); ?></p>
                        <a href="message_view.php?id=<?php echo (int) $hm['id']; ?>" style="font-size:12.5px;font-weight:700;color:var(--pub-primary);text-decoration:none;"><?php echo t('read_more'); ?> &rarr;</a>
                    </div>
                </div>
            <?php endforeach; else: ?>
                <p style="font-size:14.5px;line-height:1.8;color:var(--pub-muted);margin:0;"><?php echo nl2br(ws_e(!empty($inst['short_description']) ? (string) $inst['short_description'] : t('about_default_text'))); ?></p>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Teacher Showcase (Privacy-Enforced) -->
<?php if ($show_teachers_home): ?>
<section class="vib-sec" id="teachers">
    <div class="pub-section-head">
        <h2><?php echo t('page_teachers_title'); ?></h2>
        <a href="teachers.php" id="tdSeeAll" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
    </div>
    <?php
    $vib_td_opts = td_options_from_ws($ws, $site_teachers, ['limit' => 8]);
    echo td_filters($vib_td_opts);
    echo td_grids($site_teachers, $vib_td_opts);
    ?>
</section>
<?php endif; ?>

<!-- Photo Gallery Bento Grid -->
<?php if ($show_gallery_home && $site_gallery): ?>
<section class="vib-sec" id="gallery">
    <div class="pub-section-head">
        <h2><?php echo t('page_gallery_title'); ?></h2>
        <a href="gallery.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
    </div>
    <div class="vib-gallery-bento">
        <?php foreach (array_slice($site_gallery, 0, 5) as $gi => $g): ?>
            <a href="gallery.php" class="vib-gal-item <?php echo $gi === 0 ? 'is-wide' : ''; ?>">
                <img src="<?php echo ws_e($g['image_path']); ?>" alt="<?php echo ws_e($g['caption'] ?? ''); ?>">
                <span><?php echo ws_e($g['caption'] ?: t('photo_gallery')); ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- Student Inquiry / Contact CTA Bento Card -->
<section class="vib-sec" id="contact">
    <div class="vib-inquiry-bento">
        <div>
            <span class="pub-pill" style="margin-bottom:12px;"><?php echo t('nav_contact'); ?></span>
            <h2 style="margin:0 0 12px;font-size:clamp(22px,2.8vw,30px);font-weight:800;color:#ffffff;"><?php echo t('inquiry_cta_title'); ?></h2>
            <p style="margin:0 0 20px;font-size:15px;line-height:1.7;color:rgba(255,255,255,0.9);"><?php echo t('inquiry_cta_desc'); ?></p>
            <div style="display:flex;gap:12px;flex-wrap:wrap;">
                <a href="contact.php" class="pub-btn pub-btn-accent"><?php echo t('contact_office_btn'); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                <a href="branches.php" class="pub-btn" style="background:rgba(255,255,255,0.16);color:#ffffff;border:1px solid rgba(255,255,255,0.45);"><?php echo t('campus_tour_btn'); ?></a>
            </div>
        </div>
        <form method="POST" action="contact.php" class="vib-inquiry-form">
            <?php echo csrf_field(); ?>
            <input type="text" name="website_hp" value="" tabindex="-1" autocomplete="off" style="display:none;" aria-hidden="true">
            <div class="pub-grid-2" style="gap:10px;">
                <input type="text" name="name" class="pub-input" placeholder="<?php echo ws_e(t('your_name')); ?> *" required maxlength="150" aria-label="<?php echo ws_e(t('your_name')); ?>">
                <input type="text" name="phone" class="pub-input" placeholder="<?php echo ws_e(t('your_phone')); ?>" maxlength="30" aria-label="<?php echo ws_e(t('your_phone')); ?>">
            </div>
            <input type="text" name="subject" class="pub-input" placeholder="<?php echo ws_e(t('subject_lbl')); ?>" maxlength="200" aria-label="<?php echo ws_e(t('subject_lbl')); ?>">
            <textarea name="message" rows="3" class="pub-textarea" placeholder="<?php echo ws_e(t('your_message')); ?> *" required aria-label="<?php echo ws_e(t('your_message')); ?>"></textarea>
            <button type="submit" name="send_inquiry" class="pub-btn"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> <?php echo t('send_message_btn'); ?></button>
        </form>
    </div>
</section>

<script>
(function(){
    var slides = document.querySelectorAll('#vibHeroSlider .vib-slide');
    var dots = document.querySelectorAll('#vibHeroDots .vib-dot');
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
