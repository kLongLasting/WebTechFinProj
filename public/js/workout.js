document.addEventListener('DOMContentLoaded', () => {
  // DOM elements
  const detailsModal = document.getElementById('details-modal');
  const detailsTitle = document.getElementById('details-title');
  const detailsExerciseList = document.getElementById('details-exercise-list');
  const closeDetailsBtn = document.getElementById('close-details-btn');
  const cancelDetailsBtn = document.getElementById('cancel-details-btn');
  const startTimerBtn = document.getElementById('start-timer-btn');
  const successToggle = document.getElementById('success-toggle');
  const exerciseOptions = document.getElementById('exercise-options');
  const timerOverlay = document.getElementById('timer-overlay');
  const timerDisplay = document.getElementById('timer-display');
  const timerName = document.getElementById('timer-workout-name');
  const finishTimerBtn = document.getElementById('finish-timer-btn');
  const pauseTimerBtn = document.getElementById('pause-timer-btn');
  const minimizeTimerBtn = document.getElementById('minimize-timer-btn');
  const timerStatus = document.getElementById('timer-status');
  const restSelect = document.getElementById('rest-duration');
  const timerBox = timerOverlay ? timerOverlay.querySelector('.timer-box') : null;
  const timerProgressFill = document.getElementById('timer-progress-fill');

  let currentWorkout = { title: 'Workout', minutes: 30 };

  function describeExercise(exercise) {
    if (typeof exercise === 'string') return exercise;

    const name = String((exercise && exercise.name) || '').trim();
    if (!name) return '';

    const sets = Number(exercise.sets);
    const reps = Number(exercise.reps);
    const hasSets = Number.isInteger(sets) && sets > 0;
    const hasReps = Number.isInteger(reps) && reps > 0;

    if (hasSets && hasReps) return `${name} — ${sets} × ${reps}`;
    if (hasSets) return `${name} — ${sets} sets`;
    if (hasReps) return `${name} — ${reps} reps`;
    return name;
  }

  let timerInterval = null;
  let lastDetailsTrigger = null;

  const MIN_SESSION_SECONDS = 60;

  function getCardDuration(card) {
    const stats = card.querySelectorAll('.card-stats span');
    for (const span of stats) {
      const match = span.textContent.match(/(\d+)\s*min/i);
      if (match) return parseInt(match[1], 10);
    }
    return 30;
  }

  async function loadExercises() {
    if (!exerciseOptions) return;

    const names = new Map();

    function addName(name) {
      const clean = String(name || '').trim();
      if (!clean) return;

      const key = clean.toLowerCase();
      if (!names.has(key)) names.set(key, clean);
    }

    function renderOptions() {
      exerciseOptions.innerHTML = '';

      Array.from(names.values())
        .sort((a, b) => a.localeCompare(b))
        .forEach((name) => {
          const option = document.createElement('option');
          option.value = name;
          exerciseOptions.appendChild(option);
        });
    }

    const catalog = Array.isArray(window.GymTrackExerciseCatalog)
      ? window.GymTrackExerciseCatalog
      : [];

    catalog.forEach(addName);
    renderOptions();

    try {
      const res = await api.get('exercises.php');
      (res.data || []).forEach((exercise) => addName(exercise.exercise_name));
      renderOptions();
    } catch (err) {

      console.warn('Could not load exercises:', err.message);
    }
  }

  loadExercises();

  document.body.addEventListener('click', (e) => {
    const startBtn = e.target.closest('.start-btn');
    if (!startBtn || !detailsModal) return;

    const card = startBtn.closest('.workout-card');
    if (!card) return;

    const titleToDisplay = card.querySelector('h3').innerText;
    let exercisesToDisplay = [];

    try {
      exercisesToDisplay = JSON.parse(card.getAttribute('data-exercises') || '[]');
    } catch (err) {
      exercisesToDisplay = [];
    }

    if (!exercisesToDisplay.length) {
      exercisesToDisplay = ['No exercises listed yet.'];
    }

    currentWorkout = {
      title: titleToDisplay,
      minutes: getCardDuration(card)
    };

    lastDetailsTrigger = startBtn;

    detailsTitle.innerText = titleToDisplay;
    detailsExerciseList.innerHTML = '';
    exercisesToDisplay.forEach((exercise) => {
      const text = describeExercise(exercise);
      if (!text) return;

      const li = document.createElement('li');
      li.innerText = text;
      detailsExerciseList.appendChild(li);
    });

    detailsModal.classList.add('active');

    requestAnimationFrame(() => {
      const focusTarget = startTimerBtn || closeDetailsBtn;
      if (focusTarget) focusTarget.focus();
    });
  });

  function closeDetailsModal() {
    if (!detailsModal) return;
    detailsModal.classList.remove('active');

    if (lastDetailsTrigger) {
      lastDetailsTrigger.focus();
      lastDetailsTrigger = null;
    }
  }

  if (closeDetailsBtn) closeDetailsBtn.addEventListener('click', closeDetailsModal);
  if (cancelDetailsBtn) cancelDetailsBtn.addEventListener('click', closeDetailsModal);

  if (detailsModal) {
    detailsModal.addEventListener('click', (e) => {
      if (e.target === detailsModal) closeDetailsModal();
    });
  }

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && detailsModal && detailsModal.classList.contains('active')) {
      closeDetailsModal();
    }
  });

  const TIMER_KEY = 'gymtrack:activeTimer';

  function saveActiveTimer(data) {
    try {
      localStorage.setItem(TIMER_KEY, JSON.stringify(data));
    } catch (err) {
    }
  }

  function readActiveTimer() {
    try {
      const raw = localStorage.getItem(TIMER_KEY);
      const data = raw ? JSON.parse(raw) : null;

      if (!data || !Number.isFinite(data.minutes) || !Number.isFinite(data.startedAt)) {
        return null;
      }

      return {
        title: String(data.title || 'Workout'),
        minutes: data.minutes,
        startedAt: data.startedAt,
        sessionId: Number.isInteger(data.sessionId)
          ? data.sessionId
          : null,
        paused: !!data.paused,
        pausedAt: Number.isFinite(data.pausedAt) ? data.pausedAt : 0,
        pausedMs: Number.isFinite(data.pausedMs) ? data.pausedMs : 0,
        minimized: !!data.minimized,
        restSeconds: Number.isFinite(data.restSeconds) ? data.restSeconds : 90,
        restEndsAt: Number.isFinite(data.restEndsAt) ? data.restEndsAt : 0
      };
    } catch (err) {
      return null;
    }
  }

  function clearActiveTimer() {
    try {
      localStorage.removeItem(TIMER_KEY);
    } catch (err) {
    }
  }

  function activeElapsedMs(timer, now) {
    const resting = timer.paused && timer.pausedAt ? now - timer.pausedAt : 0;
    return Math.max(0, now - timer.startedAt - (timer.pausedMs || 0) - resting);
  }

  function startTimer(minutes, title) {
    if (!timerOverlay || !timerDisplay) return;

    const timer = {
      title,
      minutes,
      startedAt: Date.now(),
      paused: false,
      pausedAt: 0,
      pausedMs: 0,
      minimized: false,
      restSeconds: restSelect ? Number(restSelect.value) : 90,
      restEndsAt: 0
    };

    saveActiveTimer(timer);

    const sessionPromise = api
      .post('workout_session.php', {
        action: 'start',
        workout_name: title
      })
      .then((res) => {
        const sessionId = res.session_id;

        if (!sessionId) {
          throw new Error('No session ID returned by server.');
        }

        const savedTimer = readActiveTimer();

        if (savedTimer && savedTimer.startedAt === timer.startedAt) {
          saveActiveTimer({
            ...savedTimer,
            sessionId
          });
        }

        return sessionId;
      })
      .catch((err) => {
        console.warn('Could not start session:', err.message);
        return null;
      });

    runTimer({ ...timer, sessionPromise });
  }

  function runTimer({ title, minutes, startedAt, paused, pausedAt, pausedMs, minimized, restSeconds, restEndsAt, sessionId: savedSessionId,
    sessionPromise = Promise.resolve(savedSessionId ?? null) }) {
    if (!timerOverlay || !timerDisplay) return;

    const totalSeconds = Math.max(1, Math.round(minutes * 60));
    let isPaused = !!paused;
    let pauseStartedAt = pausedAt || 0;
    let pausedTotalMs = pausedMs || 0;
    let isMinimized = !!minimized;
    let restTotalSeconds = Number.isFinite(restSeconds) && restSeconds >= 0 ? restSeconds : 90;
    let restEndsAtTs = restEndsAt || 0;
    let restAlerted = restEndsAtTs > 0 && restEndsAtTs <= Date.now();
    let audioCtx = null;
    let alarmTimer = null;
    let alarmVoices = [];

    function formatClock(total) {
      const m = String(Math.floor(total / 60)).padStart(2, '0');
      const s = String(total % 60).padStart(2, '0');
      return `${m}:${s}`;
    }

    function restRemainingSeconds() {
      return restEndsAtTs ? Math.max(0, Math.ceil((restEndsAtTs - Date.now()) / 1000)) : 0;
    }

    function unlockAudio() {
      try {
        const AudioCtor = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtor) return;
        if (!audioCtx) audioCtx = new AudioCtor();
        if (audioCtx.state === 'suspended') audioCtx.resume();
      } catch (err) {
      }
    }

    function playAlarmBurst() {
      const start = audioCtx.currentTime;
      const tones = [880, 1046, 1318];

      tones.forEach((frequency, index) => {
        const at = start + index * 0.22;
        const osc = audioCtx.createOscillator();
        const gain = audioCtx.createGain();
        const voice = { osc, gain };

        alarmVoices.push(voice);

        osc.type = 'triangle';
        osc.frequency.setValueAtTime(frequency, at);
        gain.gain.setValueAtTime(0.0001, at);
        gain.gain.exponentialRampToValueAtTime(0.35, at + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, at + 0.16);

        osc.onended = () => {
          const indexOfVoice = alarmVoices.indexOf(voice);
          if (indexOfVoice !== -1) alarmVoices.splice(indexOfVoice, 1);

          try {
            osc.disconnect();
            gain.disconnect();
          } catch (err) {
          }
        };

        osc.connect(gain).connect(audioCtx.destination);
        osc.start(at);
        osc.stop(at + 0.18);
      });
    }

    function startRestAlarm() {
      try {
        const AudioCtor = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtor) return;
        if (!audioCtx) audioCtx = new AudioCtor();

        const begin = () => {
    
          if (!isPaused || restEndsAtTs === 0 || restEndsAtTs > Date.now()) return;

          playAlarmBurst();
          clearInterval(alarmTimer);
          alarmTimer = setInterval(playAlarmBurst, 1800);
        };

        if (audioCtx.state === 'suspended') {
          Promise.resolve(audioCtx.resume()).then(begin).catch(() => { });
        } else {
          begin();
        }

        if (typeof navigator.vibrate === 'function') {
          navigator.vibrate([180, 80, 180, 900, 180, 80, 180]);
        }
      } catch (err) {
      }
    }

    function stopRestAlarm() {
      clearInterval(alarmTimer);
      alarmTimer = null;

      alarmVoices.forEach(({ osc, gain }) => {
        try {
          osc.stop();
          osc.disconnect();
          gain.disconnect();
        } catch (err) {
        }
      });

      alarmVoices = [];

      if (typeof navigator.vibrate === 'function') {
        navigator.vibrate(0);
      }
    }

    function elapsedMs() {
      return activeElapsedMs({
        startedAt,
        paused: isPaused,
        pausedAt: pauseStartedAt,
        pausedMs: pausedTotalMs
      }, Date.now());
    }

    function remainingSeconds() {
      return Math.max(0, totalSeconds - Math.floor(elapsedMs() / 1000));
    }

    if (remainingSeconds() <= 0) {
      clearActiveTimer();
      return;
    }

    if (timerName) timerName.textContent = title;

    if (restSelect) {
      const match = Array.from(restSelect.options)
        .find((option) => Number(option.value) === restTotalSeconds);

      restSelect.value = match ? match.value : '90';
      restTotalSeconds = Number(restSelect.value);

      restSelect.onchange = () => {
        const next = Number(restSelect.value);
        restTotalSeconds = Number.isFinite(next) && next >= 0 ? next : 0;

        if (!isPaused) return;

        stopRestAlarm();
        restEndsAtTs = restTotalSeconds > 0 ? Date.now() + restTotalSeconds * 1000 : 0;
        restAlerted = false;

        if (restTotalSeconds > 0) unlockAudio();

        persist();
        render();
      };
    }

    function persist() {
      saveActiveTimer({
        title,
        minutes,
        startedAt,
        paused: isPaused,
        sessionId: readActiveTimer()?.sessionId ?? savedSessionId,
        pausedAt: pauseStartedAt,
        pausedMs: pausedTotalMs,
        minimized: isMinimized,
        restSeconds: restTotalSeconds,
        restEndsAt: restEndsAtTs
      });
    }

    function render() {
      const remaining = remainingSeconds();
      const restLeft = restRemainingSeconds();
      const restOver = isPaused && restEndsAtTs > 0 && restLeft <= 0;

      timerDisplay.textContent = formatClock(remaining);
      timerDisplay.classList.toggle('paused', isPaused);

      let state = 'normal';
      if (restOver) state = 'over';
      else if (isPaused) state = 'resting';
      else if (remaining <= 60) state = 'critical';
      else if (remaining <= 300) state = 'soon';

      if (timerBox) {
        timerBox.dataset.state = state;
        timerBox.classList.toggle('pulse', state === 'critical' && remaining <= 10);
      }

      if (timerProgressFill) {
        const ratio = Math.max(0, Math.min(1, remaining / totalSeconds));
        timerProgressFill.style.width = `${(ratio * 100).toFixed(2)}%`;
      }

      if (timerStatus) {
        timerStatus.hidden = !isPaused;

        if (isPaused) {
          timerStatus.dataset.state = restEndsAtTs
            ? (restLeft > 0 ? (restLeft <= 10 ? 'soon' : 'resting') : 'over')
            : 'resting';

          timerStatus.textContent = restEndsAtTs
            ? (restLeft > 0 ? `Resting — ${formatClock(restLeft)} left` : 'Rest over — resume when ready')
            : 'Resting — timer paused';
        }
      }

      if (pauseTimerBtn) {
        pauseTimerBtn.textContent = isPaused ? 'Resume' : 'Pause';
        pauseTimerBtn.setAttribute('aria-pressed', String(isPaused));
      }
    }

    function applyMinimized() {
      timerOverlay.classList.toggle('minimized', isMinimized);

      if (minimizeTimerBtn) {
        minimizeTimerBtn.textContent = isMinimized ? 'Expand' : 'Minimize';
        minimizeTimerBtn.setAttribute('aria-pressed', String(isMinimized));
      }
    }

    function toggleMinimize() {
      isMinimized = !isMinimized;
      applyMinimized();
      persist();
    }

    function stop() {
      stopRestAlarm();
      clearInterval(timerInterval);
      timerInterval = null;
      timerOverlay.classList.remove('active', 'minimized');
    }

    let finished = false;

    function togglePause() {
      if (finished) return;

      if (isPaused) {
        stopRestAlarm();
        pausedTotalMs += Date.now() - pauseStartedAt;
        pauseStartedAt = 0;
        isPaused = false;
        restEndsAtTs = 0;
        restAlerted = false;
      } else {
        isPaused = true;
        pauseStartedAt = Date.now();

        if (restTotalSeconds > 0) {
          restEndsAtTs = Date.now() + restTotalSeconds * 1000;
          restAlerted = false;
          unlockAudio();
        }
      }

      persist();
      render();
    }

    async function finish() {
      if (finished) return;
      finished = true;

      const durationSeconds = Math.max(0, Math.round(elapsedMs() / 1000));

      clearActiveTimer();
      stop();

      const sessionId = await sessionPromise;
      const tooShort = durationSeconds < MIN_SESSION_SECONDS;

      if (!tooShort && window.GymTrackSessions) {
        try {
          await window.GymTrackSessions.saveSession({
            name: title,
            durationSeconds,
            startedAt: new Date(startedAt).toISOString(),
            finishedAt: new Date().toISOString()
          });
        } catch (err) {
          console.error("Could not save workout:", err);
          showToast("Unable to save workout locally.", "error");
          return;
        }
      }

      if (sessionId) {
        try {
          await api.post('workout_session.php', {
            action: 'finish',
            session_id: sessionId,
            duration_seconds: durationSeconds
          });
        } catch (err) {
          showToast(err.message, 'error');
          return;
        }
      }

      showToast(tooShort ? 'Session under a minute was not saved.' : 'Workout saved!');
    }

    function tick() {
      if (isPaused) {
        render();

        if (restEndsAtTs && !restAlerted && Date.now() >= restEndsAtTs) {
          restAlerted = true;
          startRestAlarm();
          render();
        }

        return;
      }

      if (remainingSeconds() <= 0) {
        render();
        finish();
      } else {
        render();
      }
    }

    clearInterval(timerInterval);
    applyMinimized();
    render();
    timerOverlay.classList.add('active');

    if (pauseTimerBtn) pauseTimerBtn.onclick = togglePause;
    if (minimizeTimerBtn) minimizeTimerBtn.onclick = toggleMinimize;
    if (finishTimerBtn) finishTimerBtn.onclick = finish;

    timerInterval = setInterval(tick, 1000);
  }

  let pendingWorkout = null;

  if (startTimerBtn) {
    startTimerBtn.addEventListener('click', () => {
      closeDetailsModal();
      pendingWorkout = currentWorkout;
      if (successToggle) successToggle.checked = true;
    });
  }

  const successBtn = document.querySelector('.success-btn');
  if (successBtn) {
    successBtn.addEventListener('click', () => {
      if (!pendingWorkout) return;
      const { minutes, title } = pendingWorkout;
      pendingWorkout = null;
      startTimer(minutes, title);
    });
  }

  if (timerOverlay && timerDisplay) {
    const active = readActiveTimer();

    if (active) {
      const elapsed = Math.floor(activeElapsedMs(active, Date.now()) / 1000);

      if (elapsed < active.minutes * 60) {
        runTimer({ ...active, sessionPromise: Promise.resolve(active.sessionId) });

        if (typeof showToast === 'function') {
          showToast(active.paused ? 'Resumed your rest break' : 'Resumed your workout');
        }
      } else {

        clearActiveTimer();
      }
    }
  }
});
