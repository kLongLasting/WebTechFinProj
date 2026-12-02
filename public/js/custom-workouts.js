// Custom workouts: full CRUD against backend/custom_workouts.php using fetch.
// The database is the source of truth. `workouts` is only an in-memory cache
// so the modal can do synchronous lookups (duplicate check, edit prefill).
(function () {
  const API_URL = '../backend/custom_workouts.php';

  // kcal per minute, used for the live estimate in the modal.
  // The server recalculates the real value on save.
  const INTENSITY_RATES = { low: 5, medium: 8, high: 12 };
  const INTENSITY_LABELS = { low: 'Low', medium: 'Medium', high: 'High' };

  let workouts = [];

  function normalizeIntensity(value) {
    return Object.prototype.hasOwnProperty.call(INTENSITY_RATES, value) ? value : '';
  }

  function estimateKcal(duration, intensity) {
    const rate = INTENSITY_RATES[normalizeIntensity(intensity)];
    if (!rate) return 0;

    const minutes = Number(duration);
    if (!Number.isFinite(minutes) || minutes <= 0) return 0;

    return Math.max(1, Math.round(minutes * rate));
  }

  // Convert a server record into the shape the UI uses.
  function fromServer(row) {
    return {
      id: String(row.custom_workout_id),
      name: String(row.name || 'Custom Workout'),
      type: String(row.type || 'strength'),
      duration: Number(row.duration) || 30,
      intensity: normalizeIntensity(row.intensity),
      kcal: Number(row.kcal) || 0,
      exercises: Array.isArray(row.exercises) ? row.exercises : [],
      createdAt: row.created_at || null,
      updatedAt: row.updated_at || null
    };
  }

  async function request(method, query, body) {
    const response = await fetch(API_URL + (query || ''), {
      method,
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json'
      },
      body: body === undefined ? undefined : JSON.stringify(body)
    });

    let data = null;
    try {
      data = await response.json();
    } catch (err) {
      data = null;
    }

    if (!response.ok || !data || data.success !== true) {
      const error = new Error((data && data.message) || `Request failed (${response.status})`);
      error.status = response.status;
      throw error;
    }

    return data;
  }

  // ---- Cache accessors (synchronous) ----
  function read() {
    return workouts.slice();
  }

  // ---- CRUD (asynchronous, hits the database) ----
  async function load() {
    const data = await request('GET');
    workouts = (data.workouts || []).map(fromServer);
    return read();
  }

  async function create(data) {
    const result = await request('POST', '', {
      name: data.name,
      type: data.type,
      duration: data.duration,
      intensity: data.intensity,
      exercises: data.exercises
    });

    const workout = fromServer(result.workout);
    workouts.unshift(workout);
    return workout;
  }

  async function update(id, data) {
    const result = await request('PUT', `?id=${encodeURIComponent(id)}`, {
      name: data.name,
      type: data.type,
      duration: data.duration,
      intensity: data.intensity,
      exercises: data.exercises
    });

    const workout = fromServer(result.workout);
    const index = workouts.findIndex((item) => item.id === String(id));

    if (index === -1) workouts.unshift(workout);
    else workouts[index] = workout;

    return workout;
  }

  async function remove(id) {
    await request('DELETE', `?id=${encodeURIComponent(id)}`);
    workouts = workouts.filter((item) => item.id !== String(id));
    return true;
  }

  // ---- Rendering ----
  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function createCard(workout) {
    const card = document.createElement('div');
    card.className = 'workout-card';
    card.setAttribute('data-id', workout.id);
    card.setAttribute('data-category', workout.type);
    card.setAttribute('data-custom', 'true');
    card.setAttribute('data-exercises', JSON.stringify(workout.exercises));

    const type = escapeHtml(workout.type);
    const name = escapeHtml(workout.name);
    const intensity = normalizeIntensity(workout.intensity);
    const intensityLabel = INTENSITY_LABELS[intensity] || '';
    const kcal = Number(workout.kcal) > 0
      ? Math.round(Number(workout.kcal))
      : estimateKcal(workout.duration, intensity);
    const energy = kcal > 0 ? `🔥 ${kcal} kcal` : '🔥 Custom';
    const energyTitle = intensityLabel ? `${intensityLabel} intensity` : 'Custom workout';

    card.innerHTML = `
      <div class="card-image" style="background-image: url('Images/${type}.jpg');">
        <span class="tag ${type}">${type}</span>
        <button type="button" class="edit-workout-btn" aria-label="Edit ${name}" title="Edit workout">&#9998;</button>
        <button type="button" class="delete-workout-btn" aria-label="Delete ${name}" title="Delete workout">&times;</button>
      </div>
      <div class="card-content">
        <h3>${name}</h3>
        <div class="card-stats">
          <span>⏱ ${workout.duration} min</span>
          <span title="${escapeHtml(energyTitle)}">${energy}</span>
        </div>
        <button class="start-btn">Start Workout</button>
      </div>
    `;

    return card;
  }

  // Draw every cached workout into the grid (newest first).
  function renderSaved() {
    const grid = document.querySelector('.workout-grid');
    if (!grid) return;

    grid.querySelectorAll('.workout-card[data-custom="true"]').forEach((card) => card.remove());

    // The cache is newest-first; prepend oldest-first so the newest ends on top.
    workouts.slice().reverse().forEach((workout) => {
      grid.prepend(createCard(workout));
    });
  }

  async function init() {
    try {
      await load();
    } catch (err) {
      workouts = [];

      // 401 just means the visitor is not logged in; stay quiet in that case.
      if (err.status !== 401 && typeof showToast === 'function') {
        showToast(err.message || 'Could not load custom workouts.', 'error');
      }
    }

    renderSaved();
  }

  // Delete a workout without reloading the page.
  document.body.addEventListener('click', async (event) => {
    const button = event.target.closest('.delete-workout-btn');
    if (!button || button.disabled) return;

    const card = button.closest('.workout-card');
    if (!card) return;

    const name = card.querySelector('h3').textContent;
    if (!window.confirm(`Delete "${name}"? This cannot be undone.`)) return;

    button.disabled = true;

    try {
      await remove(card.getAttribute('data-id'));
      card.remove();

      if (typeof showToast === 'function') showToast('Workout deleted');
    } catch (err) {
      button.disabled = false;

      // Already gone on the server: drop the stale card.
      if (err.status === 404) {
        workouts = workouts.filter((item) => item.id !== card.getAttribute('data-id'));
        card.remove();
      }

      if (typeof showToast === 'function') {
        showToast(err.message || 'Could not delete the workout.', 'error');
      }
    }
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  window.GymTrackCustomWorkouts = {
    read,
    load,
    create,
    update,
    remove,
    createCard,
    renderSaved,
    estimateKcal
  };
})();