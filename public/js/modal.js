// Custom workout modal: open/close behavior and saving a custom workout

const modalToggle = document.querySelector('#modal-toggle');
const overlay = document.querySelector('.modal-overlay');
const modalBox = document.querySelector('.modal');
const createBtn = document.querySelector('.create-btn');
const workoutName = document.querySelector('#workoutName');
const modalTitle = document.getElementById('modal-title');
const saveWorkoutBtn = document.getElementById('save-workout-btn');

const INTENSITY_LABELS = { low: 'Low', medium: 'Medium', high: 'High' };

// Update the live calorie estimate under the duration and intensity fields.
function updateKcalEstimate() {
  const estimateEl = document.getElementById('workout-kcal-estimate');
  if (!estimateEl) return;

  const durationField = document.getElementById('workoutDuration');
  const intensityField = document.getElementById('workoutIntensity');
  const minutes = Number(durationField ? durationField.value : '');
  const intensity = intensityField ? intensityField.value : '';
  const intensityValue = INTENSITY_LABELS[intensity] ? intensity : '';

  if (!Number.isFinite(minutes) || minutes < 1 || !intensityValue ||
      typeof GymTrackCustomWorkouts === 'undefined') {
    estimateEl.textContent = 'Enter a duration and intensity to estimate calories.';
    return;
  }

  const kcal = GymTrackCustomWorkouts.estimateKcal(minutes, intensityValue);
  estimateEl.innerHTML =
    `Estimated burn: <strong>${kcal} kcal</strong> ` +
    `(${INTENSITY_LABELS[intensityValue]} intensity).`;
}

// Remember what opened the modal so focus can return to it
let lastTrigger = null;
let editingWorkoutId = null;

function isOpen() {
  return !!(modalToggle && modalToggle.checked);
}

function openModal(trigger) {
  lastTrigger = trigger || lastTrigger;
  modalToggle.checked = true;          // CSS shows/hides the modal
  document.body.style.overflow = 'hidden';
  if (workoutName) workoutName.focus();
}

function closeModal() {
  if (!modalToggle) return;
  modalToggle.checked = false;
  document.body.style.overflow = '';
  if (lastTrigger) lastTrigger.focus();
}

// Mark the modal box as a dialog
if (modalBox) {
  modalBox.setAttribute('role', 'dialog');
  modalBox.setAttribute('aria-modal', 'true');
}

if (modalToggle && overlay) {
  // Open when "+ Custom Workout" is clicked
  if (createBtn) {
    createBtn.addEventListener('click', (event) => {
      // Stop the label's default checkbox toggle from reopening/undoing this.
      event.preventDefault();
      resetForm();
      openModal(createBtn);
    });
  }

  // Close on × or Cancel. Same label caveat as above.
  document.querySelectorAll('.modal .close-btn, .modal .btn-cancel').forEach((el) => {
    el.addEventListener('click', (event) => {
      event.preventDefault();
      closeModal();
    });
  });

  // Close when clicking the dark background
  overlay.addEventListener('click', (e) => {
    if (e.target === overlay) closeModal();
  });

  // Close on Escape
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && isOpen()) closeModal();
  });
} else {
  console.warn('Custom workout modal elements not found on this page.');
}

// Replace the exercise rows with the saved ones, keeping at least one row.
function setExerciseRows(exercises) {
  const list = document.querySelector('.exercise-list');
  if (!list || typeof createExerciseRow !== 'function') return;

  list.innerHTML = '';

  if (!exercises.length) {
    list.appendChild(createExerciseRow());
  } else {
    exercises.slice(0, 10).forEach((exercise) => {
      list.appendChild(createExerciseRow(exercise));
    });
  }

  if (typeof updateButtons === 'function') updateButtons();
}

function resetForm() {
  editingWorkoutId = null;

  if (modalTitle) modalTitle.textContent = 'Create Custom Workout';
  if (saveWorkoutBtn) saveWorkoutBtn.textContent = 'Save Workout';

  const name = document.getElementById('workoutName');
  const type = document.getElementById('workoutType');
  const duration = document.getElementById('workoutDuration');
  const intensity = document.getElementById('workoutIntensity');

  if (name) {
    name.value = '';
    name.removeAttribute('aria-invalid');
  }

  if (type) type.value = 'strength';

  if (duration) {
    duration.value = '';
    duration.removeAttribute('aria-invalid');
  }

  if (intensity) {
    intensity.value = '';
    intensity.removeAttribute('aria-invalid');
  }

  updateKcalEstimate();
  setExerciseRows([]);
}

function openEditModal(workout, trigger) {
  if (!workout) return;

  editingWorkoutId = workout.id;

  const name = document.getElementById('workoutName');
  const type = document.getElementById('workoutType');
  const duration = document.getElementById('workoutDuration');
  const intensity = document.getElementById('workoutIntensity');

  if (name) {
    name.value = workout.name;
    name.removeAttribute('aria-invalid');
  }

  if (type) type.value = workout.type;

  if (duration) {
    duration.value = workout.duration;
    duration.removeAttribute('aria-invalid');
  }

  if (intensity) {
    // Old custom workouts have no intensity yet, so force a choice.
    intensity.value = INTENSITY_LABELS[workout.intensity] ? workout.intensity : '';
    intensity.removeAttribute('aria-invalid');
  }

  updateKcalEstimate();
  setExerciseRows(Array.isArray(workout.exercises) ? workout.exercises : []);

  if (modalTitle) modalTitle.textContent = 'Edit Custom Workout';
  if (saveWorkoutBtn) saveWorkoutBtn.textContent = 'Update Workout';

  openModal(trigger);
}

function markInvalid(input, message) {
  if (typeof showToast === 'function') showToast(message, 'error');
  if (!input) return;

  input.setAttribute('aria-invalid', 'true');
  input.focus();
  if (typeof input.select === 'function') input.select();
}

['workoutName', 'workoutDuration'].forEach((id) => {
  const input = document.getElementById(id);
  if (input) input.addEventListener('input', () => input.removeAttribute('aria-invalid'));
});

const durationField = document.getElementById('workoutDuration');
const intensityField = document.getElementById('workoutIntensity');

if (durationField) durationField.addEventListener('input', updateKcalEstimate);

if (intensityField) {
  intensityField.addEventListener('change', () => {
    intensityField.removeAttribute('aria-invalid');
    updateKcalEstimate();
  });
}

if (saveWorkoutBtn) {
  let isSaving = false;

  saveWorkoutBtn.addEventListener('click', async () => {
    if (isSaving) return;

    const nameField = document.getElementById('workoutName');
    const nameInput = nameField.value.trim();
    const typeInput = document.getElementById('workoutType').value;
    const rawDuration = durationField.value.trim();
    const intensityInput = intensityField ? intensityField.value : '';
    const durationInput = Number(rawDuration);

    // Exercises come from exercises.js (single source of truth)
    const customExercises = typeof getExercises === 'function' ? getExercises() : [];

    if (nameInput === '') {
      markInvalid(nameField, 'Please enter a workout name!');
      return;
    }

    if (typeof GymTrackCustomWorkouts === 'undefined') {
      showToast('Workout storage is unavailable.', 'error');
      return;
    }

    if (rawDuration === '') {
      markInvalid(durationField, 'Please enter the workout duration.');
      return;
    }

    if (!Number.isFinite(durationInput) || durationInput < 1 || durationInput > 180) {
      markInvalid(durationField, 'Duration must be between 1 and 180 minutes.');
      return;
    }

    if (!INTENSITY_LABELS[intensityInput]) {
      markInvalid(intensityField, 'Please choose an intensity level.');
      return;
    }

    // Quick client-side check; the server enforces this too.
    const duplicate = GymTrackCustomWorkouts.read().some((workout) =>
      workout.id !== editingWorkoutId &&
      String(workout.name || '').trim().toLowerCase() === nameInput.toLowerCase()
    );

    if (duplicate) {
      markInvalid(nameField, 'A custom workout with that name already exists.');
      return;
    }

    const workoutGrid = document.querySelector('.workout-grid');
    if (!workoutGrid) return;

    const payload = {
      name: nameInput,
      type: typeInput,
      duration: durationInput,
      intensity: intensityInput,
      exercises: customExercises
    };

    const targetId = editingWorkoutId;

    isSaving = true;
    saveWorkoutBtn.disabled = true;

    try {
      let card;

      if (targetId) {
        // UPDATE: save to the database, then swap the card in place.
        const updatedWorkout = await GymTrackCustomWorkouts.update(targetId, payload);
        const oldCard = document.querySelector(`.workout-card[data-id="${targetId}"]`);

        card = GymTrackCustomWorkouts.createCard(updatedWorkout);

        if (oldCard) oldCard.replaceWith(card);
        else workoutGrid.prepend(card);

        // Keep focus on the card after the old edit button is replaced.
        const updatedEditBtn = card.querySelector('.edit-workout-btn');
        if (updatedEditBtn) lastTrigger = updatedEditBtn;
      } else {
        // CREATE: save to the database, then add the card to the top.
        const savedWorkout = await GymTrackCustomWorkouts.create(payload);

        card = GymTrackCustomWorkouts.createCard(savedWorkout);
        workoutGrid.prepend(card);
      }

      // A category filter would hide the card, so show everything again.
      const allFilter = document.getElementById('filter-all');
      if (allFilter) allFilter.checked = true;

      card.scrollIntoView({ behavior: 'smooth', block: 'center' });
      card.classList.add('just-added');
      setTimeout(() => card.classList.remove('just-added'), 1600);

      if (typeof showToast === 'function') {
        showToast(targetId ? 'Workout updated' : 'Custom workout added');
      }

      resetForm();
      closeModal();
    } catch (error) {
      console.error('Failed to save custom workout:', error);

      if (error.status === 409) {
        markInvalid(nameField, error.message);
      } else if (typeof showToast === 'function') {
        showToast(error.message || 'Could not save the workout.', 'error');
      }
    } finally {
      isSaving = false;
      saveWorkoutBtn.disabled = false;
    }
  });
}

// Custom cards only render the edit button.
document.body.addEventListener('click', (event) => {
  const button = event.target.closest('.edit-workout-btn');
  if (!button || typeof GymTrackCustomWorkouts === 'undefined') return;

  const card = button.closest('.workout-card');
  if (!card) return;

  const id = card.getAttribute('data-id');
  const workout = GymTrackCustomWorkouts.read().find((item) => item.id === id);
  if (workout) openEditModal(workout, button);
});
