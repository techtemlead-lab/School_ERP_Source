<?php
/**
 * templates/home_metro.php
 * -----------------------------------------------------------
 * "Metro" — Compact Dual-Column Magazine & Action Dock
 * Inspired by Harrow, Raffles Institution, Dulwich, and Glenrich International School.
 */
$mtr_lang = function_exists('current_lang') ? current_lang() : 'en';
$mtr_admission_on = function_exists('sp_module_enabled') ? sp_module_enabled('admission') : true;

$mtr_about = '';
if (!empty($site_about_content[0]['content'])) {
    $mtr_about = mb_strimwidth(strip_tags((string) $site_about_content[0]['content']), 0, 260, '...');
} elseif (!empty($inst['short_description'])) {
    $mtr_about = mb_strimwidth((string) $inst['short_description'], 0, 260, '...');
} else {
    $mtr_about = mb_strimwidth(t('about_default_text'), 0, 260, '...');
}
?>
<style>
    .mtr-wrap {
        max-width: 1220px;
        margin: 0 auto;
        padding: 24px 20px 0;
    }
    .mtr-top-grid {
        display: grid;
        grid-template-columns: 7fr 5fr;
        gap: 22px;
        align-items: stretch;
    }
    .mtr-left-col {
        display: flex;
        flex-direction: column;
        gap: 18px;
        min-width: 0;
    }
    .mtr-hero {
        position: relative;
        height: 360px;
        border-radius: 16px;
        overflow: hidden;
        background: var(--pub-hero-bg);
        box-shadow: var(--pub-shadow);
    }
    .mtr-slide {
        position: absolute;
        inset: 0;
        opacity: 0;
        transition: opacity 0.6s ease;
        display: flex;
        align-items: flex-end;
        pointer-events: none;
    }
    .mtr-slide.active {
        opacity: 1;
        z-index: 2;
        pointer-events: auto;
    }
    .mtr-slide img {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .mtr-slide-scrim {
        position: absolute;
        inset: 0;
        background: linear-gradient(180deg, rgba(15, 23, 42, 0.2) 0%, rgba(15, 23, 42, 0.88) 100%);
    }
    .mtr-slide-body {
        position: relative;
        z-index: 2;
        padding: 26px;
        color: #ffffff;
        width: 100%;
    }
    .mtr-slide-body h2 {
        margin: 0 0 8px;
        font-size: clamp(22px, 2.6vw, 32px);
        font-weight: 800;
        line-height: 1.22;
        color: #ffffff;
    }
    .mtr-slide-body p {
        margin: 0 0 16px;
        font-size: 14.5px;
        color: rgba(255, 255, 255, 0.9);
        max-width: 560px;
    }
    .mtr-dots {
        position: absolute;
        top: 16px;
        right: 16px;
        z-index: 4;
        display: flex;
        gap: 6px;
    }
    .mtr-dot {
        width: 9px;
        height: 9px;
        border-radius: 999px;
        border: 0;
        background: rgba(255, 255, 255, 0.5);
        cursor: pointer;
        padding: 0;
    }
    .mtr-dot.active {
        width: 24px;
        background: var(--pub-accent);
    }

    .mtr-about-strip {
        background: #ffffff;
        border: 1px solid var(--pub-border);
        border-radius: 14px;
        padding: 20px 22px;
        box-shadow: var(--pub-shadow);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        flex: 1;
    }

    .mtr-dock {
        background: #ffffff;
        border: 1px solid var(--pub-border);
        border-top: 4px solid var(--pub-primary);
        border-radius: 16px;
        padding: 18px 20px;
        box-shadow: var(--pub-shadow);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 16px;
        min-width: 0;
    }
    .mtr-dock-tabs {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
        background: #f1f5f9;
        padding: 5px;
        border-radius: 10px;
    }
    .mtr-tab-btn {
        border: 0;
        background: transparent;
        color: var(--pub-primary);
        font-family: inherit;
        font-size: 13px;
        font-weight: 700;
        padding: 8px 10px;
        border-radius: 8px;
        cursor: pointer;
        transition: background 0.15s, color 0.15s;
    }
    .mtr-tab-btn.active {
        background: var(--pub-primary);
        color: var(--pub-on-primary);
    }
    .mtr-dock-list {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 8px;
    }
    .mtr-dock-list li a {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 9px 11px;
        border-radius: 9px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: var(--pub-primary);
        text-decoration: none;
        font-size: 13px;
        font-weight: 700;
    }
    .mtr-dock-list li a:hover {
        background: var(--pub-surface);
        border-color: var(--pub-primary);
    }

    .mtr-portal-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
    }
    .mtr-portal-tile {
        display: flex;
        align-items: center;
        gap: 9px;
        padding: 10px 12px;
        border-radius: 10px;
        background: var(--pub-surface);
        color: var(--pub-primary);
        text-decoration: none;
        font-size: 12.5px;
        font-weight: 800;
        border: 1px solid rgba(15, 23, 42, 0.08);
        transition: transform 0.15s, background 0.15s;
    }
    .mtr-portal-tile:hover {
        transform: translateY(-2px);
        background: var(--pub-primary);
        color: var(--pub-on-primary);
    }
    .mtr-portal-tile.is-accent {
        background: var(--pub-accent);
        color: var(--pub-on-accent);
    }

    .mtr-sec {
        max-width: 1220px;
        margin: 0 auto;
        padding: 36px 20px 0;
    }
    .mtr-mag-tabs {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 18px;
    }
    .mtr-mag-tab {
        border: 1.5px solid #cbd5e1;
        background: #ffffff;
        color: var(--pub-primary);
        font-family: inherit;
        font-size: 13.5px;
        font-weight: 700;
        padding: 8px 16px;
        border-radius: 999px;
        cursor: pointer;
    }
    .mtr-mag-tab.active {
        background: var(--pub-primary);
        color: var(--pub-on-primary);
        border-color: var(--pub-primary);
    }

    .mtr-stat-row {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
    }
    .mtr-stat-card {
        background: var(--pub-primary);
        color: #ffffff;
        border-radius: 12px;
        padding: 18px 16px;
        text-align: center;
    }
    .mtr-stat-card strong {
        display: block;
        font-size: 26px;
        line-height: 1.15;
    }
    .mtr-stat-card span {
        display: block;
        font-size: 12.5px;
        margin-top: 5px;
        color: rgba(255, 255, 255, 0.88);
        font-weight: 600;
    }

    @media (max-width: 992px) {
        .mtr-top-grid {
            grid-template-columns: 1fr;
        }
        .mtr-stat-row {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 640px) {
        .mtr-wrap,
        .mtr-sec {
            padding-left: 14px;
            padding-right: 14px;
        }
        .mtr-hero {
            height: 310px;
        }
        .mtr-portal-grid,
        .mtr-stat-row {
            grid-template-columns: 1fr;
        }
    }
</style>

<!-- Asymmetric 7 / 5 Hero + Live Action Dock -->
<section class="mtr-wrap">
    <div class="mtr-top-grid">
        <div class="mtr-left-col">
            <div class="mtr-hero" id="mtrHeroSlider">
                <?php if ($site_sliders): foreach ($site_sliders as $idx => $s):
                    $sBtnLink = !empty($s['button_link']) ? erp_safe_url($s['button_link'], true) : '';
            if (!$mtr_admission_on && $sBtnLink !== '' && stripos($sBtnLink, 'admission') !== false) {
                $sBtnLink = '';
            }
                ?>
                    <div class="mtr-slide <?php echo $idx === 0 ? 'active' : ''; ?>">
                        <img src="<?php echo ws_e($s['image_path']); ?>" alt="<?php echo ws_e($s['title']); ?>">
                        <div class="mtr-slide-scrim"></div>
                        <div class="mtr-slide-body">
                            <span class="pub-pill" style="margin-bottom:10px;"><?php echo ws_e($inst['institute_name'] ?? 'Your School Name'); ?></span>
                            <h2><?php echo ws_e($s['title']); ?></h2>
                            <?php if (!empty($s['subtitle'])): ?>
                                <p><?php echo ws_e($s['subtitle']); ?></p>
                            <?php endif; ?>
                            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                                <?php if ($mtr_admission_on): ?>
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
                    <div class="mtr-slide active">
                        <div class="mtr-slide-scrim"></div>
                        <div class="mtr-slide-body">
                            <span class="pub-pill" style="margin-bottom:10px;"><?php echo t('eiin_label'); ?>: <?php echo ws_e($inst['eiin_no'] ?? '123456'); ?></span>
                            <h2><?php echo ws_e($inst['institute_name'] ?? 'Your School Name'); ?></h2>
                            <p><?php echo ws_e(!empty($inst['slogan']) ? $inst['slogan'] : t('about_default_text')); ?></p>
                            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                                <?php if ($mtr_admission_on): ?>
                                    <a href="admission_form.php" class="pub-btn pub-btn-accent"><?php echo t('admission_apply_btn'); ?></a>
                                <?php endif; ?>
                                <a href="academics.php" class="pub-btn"><?php echo t('explore_academics_btn'); ?></a>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                <?php if (count($site_sliders) > 1): ?>
                    <div class="mtr-dots" id="mtrHeroDots">
                        <?php foreach ($site_sliders as $idx => $s): ?>
                            <button type="button" class="mtr-dot <?php echo $idx === 0 ? 'active' : ''; ?>" aria-label="Slide <?php echo $idx + 1; ?>" data-slide="<?php echo $idx; ?>"></button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="mtr-about-strip" id="about">
                <div>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:8px;">
                        <h3 style="margin:0;font-size:18px;font-weight:800;color:var(--pub-primary);"><?php echo t('about_heading'); ?></h3>
                        <a href="about.php" style="font-size:13px;font-weight:700;color:var(--pub-accent-ink);text-decoration:none;"><?php echo t('read_more'); ?> &rarr;</a>
                    </div>
                    <p style="margin:0;font-size:14px;line-height:1.7;color:#334155;"><?php echo nl2br(ws_e($mtr_about)); ?></p>
                </div>
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
                    <a href="about.php" class="pub-btn" style="padding:8px 14px;font-size:13px;"><?php echo t('nav_about'); ?></a>
                    <a href="why_choose.php" class="pub-btn pub-btn-outline" style="padding:8px 14px;font-size:13px;"><?php echo t('why_choose_us'); ?></a>
                    <a href="branches.php" class="pub-btn pub-btn-outline" style="padding:8px 14px;font-size:13px;"><?php echo t('nav_branches'); ?></a>
                </div>
            </div>
        </div>

        <!-- Right 5-Column Live Notice + Downloads + Quick Portals Dock -->
        <aside class="mtr-dock" aria-label="<?php echo ws_e(t('live_dock_title')); ?>">
            <div>
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
                    <h3 style="margin:0;font-size:16px;font-weight:800;color:var(--pub-primary);"><i class="fa-solid fa-bolt" style="color:var(--pub-accent-ink);margin-right:6px;" aria-hidden="true"></i><?php echo t('live_dock_title'); ?></h3>
                </div>
                <div class="mtr-dock-tabs" role="tablist">
                    <button type="button" class="mtr-tab-btn active" role="tab" aria-selected="true" data-dock-tab="notices"><?php echo t('tab_notices'); ?></button>
                    <button type="button" class="mtr-tab-btn" role="tab" aria-selected="false" data-dock-tab="downloads"><?php echo t('tab_downloads'); ?></button>
                </div>
            </div>

            <div data-dock-panel="notices">
                <ul class="mtr-dock-list">
                    <?php if ($show_notices_home && $site_notices): foreach (array_slice($site_notices, 0, 5) as $n): ?>
                        <li>
                            <a href="notice_view.php?id=<?php echo (int) $n['id']; ?>">
                                <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?php echo ws_e($n['title']); ?></span>
                                <span style="font-size:11px;color:var(--pub-muted);flex-shrink:0;"><?php echo site_bn_date((string) $n['notice_date']); ?></span>
                            </a>
                        </li>
                    <?php endforeach; else: ?>
                        <li style="font-size:13.5px;color:var(--pub-muted);padding:10px 0;"><?php echo t('no_notice_found'); ?></li>
                    <?php endif; ?>
                </ul>
                <div style="margin-top:10px;text-align:right;">
                    <a href="notices.php" style="font-size:12.5px;font-weight:700;color:var(--pub-primary);text-decoration:none;"><?php echo t('all_notices'); ?> &rarr;</a>
                </div>
            </div>

            <div data-dock-panel="downloads" style="display:none;">
                <ul class="mtr-dock-list">
                    <?php if (!empty($site_downloads)): foreach (array_slice($site_downloads, 0, 5) as $dl):
                        $dlHref = !empty($dl['file_path']) ? (string) $dl['file_path'] : erp_safe_url((string) ($dl['external_url'] ?? ''), true);
                        if ($dlHref === '') continue;
                    ?>
                        <li>
                            <a href="<?php echo ws_e($dlHref); ?>" target="_blank" rel="noopener noreferrer">
                                <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">[<?php echo ws_e($dl['category']); ?>] <?php echo ws_e($dl['title']); ?></span>
                                <i class="fa-solid fa-download" aria-hidden="true"></i>
                            </a>
                        </li>
                    <?php endforeach; else: ?>
                        <li style="font-size:13.5px;color:var(--pub-muted);padding:10px 0;"><?php echo t('no_downloads_found'); ?></li>
                    <?php endif; ?>
                </ul>
                <div style="margin-top:10px;text-align:right;">
                    <a href="academics.php#downloads" style="font-size:12.5px;font-weight:700;color:var(--pub-primary);text-decoration:none;"><?php echo t('nav_syllabus_downloads'); ?> &rarr;</a>
                </div>
            </div>

            <div>
                <div style="font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:0.6px;color:var(--pub-muted);margin-bottom:8px;"><?php echo t('quick_portals_title'); ?></div>
                <div class="mtr-portal-grid">
                    <?php if ($mtr_admission_on): ?>
                        <a href="admission_form.php" class="mtr-portal-tile is-accent"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> <?php echo t('admission_apply_btn'); ?></a>
                    <?php endif; ?>
                    <a href="academic_result.php" class="mtr-portal-tile"><i class="fa-solid fa-square-poll-vertical" aria-hidden="true"></i> <?php echo t('nav_result_academic'); ?></a>
                    <a href="result_statistics.php" class="mtr-portal-tile"><i class="fa-solid fa-chart-column" aria-hidden="true"></i> <?php echo t('nav_result_stats'); ?></a>
                    <a href="<?php echo erp_is_demo() ? '/student/' : 'student/login.php'; ?>" class="mtr-portal-tile"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i> <?php echo t('student_login'); ?></a>
                    <a href="<?php echo erp_is_demo() ? '/teacher/' : 'teacher/login.php'; ?>" class="mtr-portal-tile"><i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i> <?php echo t('teacher_login'); ?></a>
                    <a href="admin/index.php" class="mtr-portal-tile"><i class="fa-solid fa-user-shield" aria-hidden="true"></i> <?php echo t('admin_login'); ?></a>
                </div>
            </div>
        </aside>
    </div>
</section>

<?php if (isset($hdr_breaking_news_position) && $hdr_breaking_news_position === 'below_hero'):
    site_render_breaking_news_bar($hdr_breaking_news ?? []);
endif; ?>

<!-- Tabbed News, Events & Careers Magazine -->
<section class="mtr-sec" id="news">
    <div class="pub-card">
        <div class="pub-section-head" style="margin-bottom:14px;">
            <h2><?php echo t('nav_news_label'); ?></h2>
            <div class="mtr-mag-tabs" role="tablist">
                <button type="button" class="mtr-mag-tab active" role="tab" aria-selected="true" data-mag-tab="news"><?php echo t('tab_news'); ?></button>
                <?php if ($show_events_home): ?>
                    <button type="button" class="mtr-mag-tab" role="tab" aria-selected="false" data-mag-tab="events"><?php echo t('tab_events'); ?></button>
                <?php endif; ?>
                <button type="button" class="mtr-mag-tab" role="tab" aria-selected="false" data-mag-tab="careers"><?php echo t('nav_career'); ?></button>
            </div>
        </div>

        <div data-mag-panel="news">
            <?php if ($site_news): ?>
                <div class="pub-grid-3">
                    <?php foreach ($site_news as $nw): ?>
                        <article style="border:1px solid var(--pub-border);border-radius:12px;padding:16px;background:#f8fafc;">
                            <div style="font-size:12px;font-weight:700;color:var(--pub-accent-ink);margin-bottom:6px;"><?php echo site_bn_date((string) $nw['news_date']); ?></div>
                            <h3 style="margin:0 0 8px;font-size:16px;font-weight:800;color:var(--pub-primary);"><a href="news.php?id=<?php echo (int) $nw['id']; ?>" style="color:inherit;text-decoration:none;"><?php echo ws_e($nw['title']); ?></a></h3>
                            <?php if (!empty($nw['short_desc'])): ?><p style="margin:0;font-size:13.5px;color:var(--pub-muted);line-height:1.6;"><?php echo ws_e(mb_strimwidth((string) $nw['short_desc'], 0, 110, '...')); ?></p><?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="pub-empty"><?php echo t('page_news_sub'); ?></div>
            <?php endif; ?>
            <div style="margin-top:14px;text-align:right;"><a href="news.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a></div>
        </div>

        <?php if ($show_events_home): ?>
        <div data-mag-panel="events" style="display:none;">
            <?php if ($site_events): ?>
                <div class="pub-grid-2">
                    <?php foreach ($site_events as $ev): ?>
                        <article style="border:1px solid var(--pub-border);border-radius:12px;padding:16px;background:#f8fafc;">
                            <span class="pub-pill" style="margin-bottom:8px;"><?php echo site_bn_date((string) $ev['event_date']); ?></span>
                            <h3 style="margin:0 0 6px;font-size:16px;font-weight:800;color:var(--pub-primary);"><a href="events.php?id=<?php echo (int) $ev['id']; ?>" style="color:inherit;text-decoration:none;"><?php echo ws_e($ev['title']); ?></a></h3>
                            <?php if (!empty($ev['location'])): ?><div style="font-size:13px;color:var(--pub-muted);"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> <?php echo ws_e($ev['location']); ?></div><?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="pub-empty"><?php echo t('no_events_found'); ?></div>
            <?php endif; ?>
            <div style="margin-top:14px;text-align:right;"><a href="events.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a></div>
        </div>
        <?php endif; ?>

        <div data-mag-panel="careers" style="display:none;">
            <?php if ($site_careers): ?>
                <div class="pub-grid-3">
                    <?php foreach ($site_careers as $cr): ?>
                        <article style="border:1px solid var(--pub-border);border-radius:12px;padding:16px;background:#f8fafc;">
                            <h3 style="margin:0 0 6px;font-size:16px;font-weight:800;color:var(--pub-primary);"><a href="careers.php" style="color:inherit;text-decoration:none;"><?php echo ws_e($cr['position_title']); ?></a></h3>
                            <?php if (!empty($cr['deadline_date'])): ?><div style="font-size:13px;color:var(--pub-muted);"><?php echo t('deadline_label'); ?> <?php echo ws_e($cr['deadline_date']); ?></div><?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="pub-empty"><?php echo t('no_careers_found'); ?></div>
            <?php endif; ?>
            <div style="margin-top:14px;text-align:right;"><a href="careers.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a></div>
        </div>
    </div>
</section>

<!-- Academic & Facilities Showcase + Leadership -->
<?php if ($site_facilities || $site_messages): ?>
<section class="mtr-sec" id="academic">
    <div class="pub-grid-2" style="align-items:start;">
        <?php if ($site_facilities): ?>
        <div class="pub-card">
            <div class="pub-section-head">
                <h2><?php echo t('nav_facilities'); ?></h2>
                <a href="academics.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
            </div>
            <div style="display:grid;gap:12px;">
                <?php foreach (array_slice($site_facilities, 0, 4) as $fac):
                    $ft = function_exists('wf_text') ? wf_text($fac, 'title', $mtr_lang) : ($fac['title'] ?? '');
                    $fd = function_exists('wf_text') ? wf_text($fac, 'description', $mtr_lang) : ($fac['description'] ?? '');
                ?>
                    <div style="padding:12px 14px;border-radius:10px;border:1px solid var(--pub-border);background:#f8fafc;">
                        <div style="font-size:15px;font-weight:800;color:var(--pub-primary);margin-bottom:4px;"><?php echo ws_e($ft); ?></div>
                        <div style="font-size:13px;color:var(--pub-muted);line-height:1.55;"><?php echo ws_e($fd); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="pub-card">
            <div class="pub-section-head">
                <h2><?php echo t('nav_messages'); ?></h2>
                <a href="messages.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('all_messages'); ?></a>
            </div>
            <?php if ($site_messages): foreach (array_slice($site_messages, 0, 2) as $hm): ?>
                <div style="display:flex;gap:14px;align-items:flex-start;padding:12px 0;border-bottom:1px solid #f1f5f9;">
                    <?php $mtrMsgAv = av_resolve_photo($hm, $ws, true); ?>
                    <img src="<?php echo ws_e($mtrMsgAv['src']); ?>" alt="<?php echo ws_e($hm['name']); ?>" style="width:58px;height:66px;border-radius:10px;object-fit:cover;border:2px solid var(--pub-accent);flex-shrink:0;" onerror="this.onerror=null;this.src='<?php echo ws_e($mtrMsgAv['fallback']); ?>';">
                    <div style="min-width:0;">
                        <div style="font-size:15px;font-weight:800;color:var(--pub-primary);"><?php echo ws_e($hm['name']); ?></div>
                        <div style="font-size:12.5px;font-weight:700;color:var(--pub-accent-ink);margin-bottom:5px;"><?php echo ws_e($hm['designation']); ?></div>
                        <p style="margin:0 0 6px;font-size:13px;color:var(--pub-muted);line-height:1.6;"><?php echo nl2br(ws_e(hm_excerpt($hm['message'], 135))); ?></p>
                        <a href="message_view.php?id=<?php echo (int) $hm['id']; ?>" style="font-size:12.5px;font-weight:700;color:var(--pub-primary);text-decoration:none;"><?php echo t('read_more'); ?> &rarr;</a>
                    </div>
                </div>
            <?php endforeach; else: ?>
                <div class="pub-empty"><?php echo t('no_message_found'); ?></div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Faculty Grid (Privacy-Enforced) -->
<?php if ($show_teachers_home): ?>
<section class="mtr-sec" id="teachers">
    <div class="pub-section-head">
        <h2><?php echo t('page_teachers_title'); ?></h2>
        <a href="teachers.php" id="tdSeeAll" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
    </div>
    <?php
    $mtr_td_opts = td_options_from_ws($ws, $site_teachers, ['limit' => 8]);
    echo td_filters($mtr_td_opts);
    echo td_grids($site_teachers, $mtr_td_opts);
    ?>
</section>
<?php endif; ?>

<!-- Board Results Highlight & Useful Educational Links Directory -->
<section class="mtr-sec">
    <div class="pub-grid-2" style="align-items:start;">
        <div class="pub-card">
            <div class="pub-section-head">
                <h2><?php echo t('board_results_heading'); ?></h2>
                <a href="result_statistics.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('nav_result_stats'); ?></a>
            </div>
            <?php if ($show_count_home): ?>
            <div class="mtr-stat-row" style="margin-bottom:16px;">
                <div class="mtr-stat-card"><strong><?php echo (int) $student_count; ?>+</strong><span><?php echo t('students_label'); ?></span></div>
                <div class="mtr-stat-card"><strong><?php echo (int) $teacher_count; ?>+</strong><span><?php echo t('teachers_label'); ?></span></div>
                <div class="mtr-stat-card"><strong><?php echo $pass_rate_display; ?></strong><span><?php echo t('pass_rate_lbl'); ?></span></div>
                <div class="mtr-stat-card"><strong><?php echo max(1, count($site_branches)); ?></strong><span><?php echo t('open_branches_lbl'); ?></span></div>
            </div>
            <?php endif; ?>
            <ul class="mtr-dock-list">
                <?php if ($site_board_results): foreach ($site_board_results as $br):
                    $brUrl = erp_safe_url($br['result_link'] ?? '', true);
                    if ($brUrl === '') continue;
                ?>
                    <li>
                        <a href="<?php echo ws_e($brUrl); ?>" target="_blank" rel="noopener noreferrer">
                            <span><?php echo ws_e($br['title']); ?><?php if (!empty($br['exam_year'])): ?> (<?php echo ws_e($br['exam_year']); ?>)<?php endif; ?></span>
                            <i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i>
                        </a>
                    </li>
                <?php endforeach; else: ?>
                    <li><a href="academic_result.php"><span><?php echo t('nav_result_academic'); ?></span><i class="fa-solid fa-angle-right" aria-hidden="true"></i></a></li>
                    <li><a href="result_statistics.php"><span><?php echo t('nav_result_stats'); ?></span><i class="fa-solid fa-angle-right" aria-hidden="true"></i></a></li>
                <?php endif; ?>
            </ul>
        </div>

        <div class="pub-card">
            <div class="pub-section-head">
                <h2><?php echo t('edu_support_links'); ?></h2>
                <a href="gallery.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('nav_gallery'); ?></a>
            </div>
            <?php if ($show_edu_links_home): ?>
            <ul class="mtr-dock-list" style="margin-bottom:16px;">
                <?php if ($site_useful_links): foreach (array_slice($site_useful_links, 0, 5) as $ul):
                    $uHref = erp_safe_url($ul['url'] ?? '', true);
                    if ($uHref === '') continue;
                ?>
                    <li>
                        <a href="<?php echo ws_e($uHref); ?>" target="_blank" rel="noopener noreferrer">
                            <span><?php echo ws_e($ul['title']); ?></span>
                            <i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i>
                        </a>
                    </li>
                <?php endforeach; else: ?>
                    <li><a href="https://moedu.gov.bd/" target="_blank" rel="noopener noreferrer"><span><?php echo t('ministry_of_edu'); ?></span><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i></a></li>
                    <li><a href="https://dshe.gov.bd/" target="_blank" rel="noopener noreferrer"><span><?php echo t('dshe_link'); ?></span><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i></a></li>
                    <li><a href="https://nctb.gov.bd/" target="_blank" rel="noopener noreferrer"><span><?php echo t('nctb_link'); ?></span><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i></a></li>
                <?php endif; ?>
            </ul>
            <?php endif; ?>
            <?php if ($show_gallery_home && $site_gallery): ?>
                <div style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;">
                    <?php foreach (array_slice($site_gallery, 0, 4) as $g): ?>
                        <a href="gallery.php" style="display:block;height:68px;border-radius:8px;overflow:hidden;border:1px solid var(--pub-border);">
                            <img src="<?php echo ws_e($g['image_path']); ?>" alt="<?php echo ws_e($g['caption'] ?? ''); ?>" style="width:100%;height:100%;object-fit:cover;display:block;">
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<script>
(function(){
    var slides = document.querySelectorAll('#mtrHeroSlider .mtr-slide');
    var dots = document.querySelectorAll('#mtrHeroDots .mtr-dot');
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

    function wireTabs(btnSel, attr, panelAttr) {
        var btns = document.querySelectorAll(btnSel);
        btns.forEach(function(b){
            b.addEventListener('click', function(){
                var target = b.getAttribute(attr);
                btns.forEach(function(x){
                    x.classList.remove('active');
                    x.setAttribute('aria-selected', 'false');
                });
                b.classList.add('active');
                b.setAttribute('aria-selected', 'true');
                document.querySelectorAll('[' + panelAttr + ']').forEach(function(p){
                    p.style.display = p.getAttribute(panelAttr) === target ? '' : 'none';
                });
            });
        });
    }
    wireTabs('[data-dock-tab]', 'data-dock-tab', 'data-dock-panel');
    wireTabs('[data-mag-tab]', 'data-mag-tab', 'data-mag-panel');
})();
</script>
