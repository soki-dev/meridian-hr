<div class="globe-page">
  <div class="globe-stage panel" id="globe-stage">
    <canvas id="globe" aria-label="<?= e(t('globe.aria')) ?>" role="img"></canvas>
    <div class="globe-legend" id="globe-legend"></div>
    <div class="globe-layers" role="group" aria-label="<?= e(t('globe.layers')) ?>">
      <button class="pill pill--sm pill--travel" type="button" data-layer="trips" aria-pressed="true"><span class="dot"></span><?= e(t('globe.layer_trips')) ?></button>
      <button class="pill pill--sm pill--jobs" type="button" data-layer="jobs" aria-pressed="false"><span class="dot"></span><?= e(t('globe.layer_jobs')) ?></button>
    </div>
    <div class="globe-controls">
      <button class="iconbtn" type="button" data-globe="spin" title="<?= e(t('globe.spin')) ?>" aria-pressed="true"><span class="ico ico-rotate"></span></button>
      <button class="iconbtn" type="button" data-globe="zoomin" title="+">+</button>
      <button class="iconbtn" type="button" data-globe="zoomout" title="−">−</button>
    </div>
    <p class="globe-note"><span class="ico ico-shield"></span><?= e(t('globe.privacy_note')) ?></p>
  </div>
  <aside class="globe-side">
    <section class="panel">
      <h2><?= e(t('globe.overview')) ?></h2>
      <div class="kpis kpis--small" id="globe-kpis"></div>
      <div id="globe-team"></div>
      <label class="filter"><?= e(t('globe.filter')) ?>
        <input type="search" id="globe-filter" placeholder="<?= e(t('globe.filter_ph')) ?>">
      </label>
    </section>
    <section class="panel" id="globe-detail">
      <h2><?= e(t('globe.locations')) ?></h2>
      <ul class="list" id="globe-list"></ul>
    </section>
  </aside>
</div>
<script type="application/json" id="globe-i18n"><?= json_encode([
    'present' => t('globe.present'), 'people' => t('globe.people'), 'none' => t('globe.none_here'),
    'onlyCounts' => t('globe.only_counts'), 'workingOn' => t('globe.working_on'), 'localTime' => t('globe.local_time'),
    'profile' => t('globe.profile'), 'back' => t('globe.back'), 'travelArcs' => t('globe.travel'), 'locations' => t('globe.locations'),
    'teamTitle' => t('globe.team'), 'teamPresent' => t('globe.team_present'), 'teamAbsent' => t('globe.team_absent'),
    'teamOff' => t('globe.team_off'), 'me' => t('globe.me'), 'languages' => t('globe.languages'),
    'openJobs' => t('globe.open_jobs'), 'tripsToday' => t('globe.trips_today'), 'until' => t('globe.until'), 'careerLink' => t('globe.career_link'),
    'place' => ['office' => t('place.office'), 'home' => t('place.home'), 'client' => t('place.client'), 'travel' => t('place.travel'), 'break' => t('place.break')],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<script src="/assets/js/globe.js"></script>
<script src="/assets/js/globe-page.js"></script>
