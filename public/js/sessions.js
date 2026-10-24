
(function () {
  const LEGACY_KEY = 'gymtrack:sessions';
  const MAX_SESSIONS = 300;

  let demoList = null;
  let migrationPromise = null;

  function makeId() {
    if (typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function') {
      return crypto.randomUUID();
    }

    return 'workout-' + Date.now() + '-' +
      Math.random().toString(36).slice(2, 12);
  }

  function normalizeSession(data) {
    const finishedAt = data.finishedAt || new Date().toISOString();

    return {
      ...data,
      id: String(data.id || makeId()),
      name: String(data.name || 'Workout'),
      durationSeconds: Math.max(
        0,
        Math.round(Number(data.durationSeconds) || 0)
      ),
      finishedAt,
      syncStatus: data.syncStatus || 'pending'
    };
  }

  function readLegacy() {
    try {
      const raw = localStorage.getItem(LEGACY_KEY);
      const list = raw ? JSON.parse(raw) : [];
      return Array.isArray(list) ? list : [];
    } catch (error) {
      console.warn('Could not read legacy workout history:', error);
      return [];
    }
  }

  async function migrateLegacySessions() {
    if (migrationPromise) return migrationPromise;

    migrationPromise = (async () => {
      const offline = window.WorkoutOffline;
      if (!offline) {
        throw new Error('Workout offline storage is not available.');
      }

      const legacy = readLegacy();
      const existing = await offline.getAllWorkouts();
      const existingIds = new Set(existing.map(session => String(session.id)));

      for (const oldSession of legacy) {
        const session = normalizeSession(oldSession);

        // Preserve existing IDs and avoid importing the same record twice.
        if (existingIds.has(session.id)) continue;

        await offline.saveWorkout({
          ...session,
          // Older local-only records have no reliable server ownership.
          // Keep them visible locally without automatically uploading them.
          syncStatus: 'local_only',
          legacy: true
        });

        existingIds.add(session.id);
      }
    })();

    try {
      await migrationPromise;
    } catch (error) {
      migrationPromise = null;
      throw error;
    }

    return migrationPromise;
  }

  async function read() {
    if (demoList) return demoList.slice();

    await migrateLegacySessions();
    return window.WorkoutOffline.getAllWorkouts();
  }

  async function saveSession(data) {
    if (demoList) {
      const session = normalizeSession(data);
      demoList = demoList.concat(session).slice(-MAX_SESSIONS);
      return session;
    }

    await migrateLegacySessions();

    const session = normalizeSession(data);

    await window.WorkoutOffline.saveWorkout({
      ...session,
      clientSessionId: session.clientSessionId || session.id,
      syncStatus: session.syncStatus || 'pending'
    });

    return session;
  }

  async function remove(id) {
    if (demoList) {
      const before = demoList.length;
      demoList = demoList.filter(
        session => String(session.id) !== String(id)
      );
      return demoList.length !== before;
    }

    await migrateLegacySessions();

    const existing = await window.WorkoutOffline.getWorkout(String(id));
    if (!existing) return false;

    await window.WorkoutOffline.removeWorkout(String(id));
    return true;
  }

  async function clear() {
    if (demoList) {
      demoList = [];
      return;
    }

    await migrateLegacySessions();
    await window.WorkoutOffline.clearWorkouts();
  }

  function seedDemo() {
    const now = Date.now();

    demoList = Array.from({ length: 18 }, (_, index) => {
      const daysAgo = index === 0 ? 0 : index * 2;
      const finishedAt = new Date(
        now - daysAgo * 24 * 60 * 60 * 1000
      ).toISOString();

      return {
        id: 'demo-' + index,
        name: [
          'Full Body Strength',
          'Cardio Blast',
          'Upper Body',
          'Leg Day',
          'Core Workout',
          'Quick HIIT'
        ][index % 6],
        durationSeconds: (20 + (index % 5) * 5) * 60,
        finishedAt,
        syncStatus: 'demo'
      };
    });

    return demoList.slice();
  }

  window.GymTrackSessions = {
    key: LEGACY_KEY,
    read,
    saveSession,
    remove,
    clear,
    seedDemo
  };
})();
