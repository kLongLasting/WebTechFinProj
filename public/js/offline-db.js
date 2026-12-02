const DB_NAME = "GymTrackOffline";
const MEMBERSHIP_STORE = "membershipRequests";
const WORKOUT_STORE = "workoutSessions";
const DB_VERSION = 6;

function openDatabase() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, DB_VERSION);

        request.onupgradeneeded = () => {
            const db = request.result;

            // Pending membership registrations
            if (!db.objectStoreNames.contains("pendingMemberships")) {
                db.createObjectStore("pendingMemberships", {
                    keyPath: "offline_id"
                });
            }

            // Membership offline requests
            if (!db.objectStoreNames.contains(MEMBERSHIP_STORE)) {
                db.createObjectStore(MEMBERSHIP_STORE, {
                    keyPath: "id"
                });
            }

            // Workout sessions
            let workoutStore;

            if (!db.objectStoreNames.contains(WORKOUT_STORE)) {
                workoutStore = db.createObjectStore(WORKOUT_STORE, {
                    keyPath: "id"
                });
            } else {
                workoutStore = request.transaction.objectStore(WORKOUT_STORE);
            }

            // Workout indexes
            if (!workoutStore.indexNames.contains("syncStatus")) {
                workoutStore.createIndex("syncStatus", "syncStatus", {
                    unique: false
                });
            }

            if (!workoutStore.indexNames.contains("finishedAt")) {
                workoutStore.createIndex("finishedAt", "finishedAt", {
                    unique: false
                });
            }
        };

        request.onsuccess = () => {
            const db = request.result;

            db.onversionchange = () => {
                db.close();
            };

            resolve(db);
        };

        request.onerror = () => reject(request.error);

        request.onblocked = () => {
            console.warn(
                "Close other GymTrack tabs to finish the database update."
            );
        };
    });
}

function transact(storeName, mode, operation) {
    return openDatabase().then(db => new Promise((resolve, reject) => {
        let result;
        const transaction = db.transaction(storeName, mode);
        const store = transaction.objectStore(storeName);

        try {
            result = operation(store);
        } catch (error) {
            db.close();
            reject(error);
            return;
        }

        transaction.oncomplete = () => {
            db.close();
            resolve(result && result.result);
        };

        transaction.onerror = () => {
            const error = transaction.error;
            db.close();
            reject(error || new Error("Database operation failed."));
        };

        transaction.onabort = () => {
            const error = transaction.error;
            db.close();
            reject(error || new Error("Database operation was cancelled."));
        };
    }));
}

/* ---------------- Membership offline queue ---------------- */

async function saveRequest(record) {
    if (!record || !record.id) {
        throw new Error("An offline request ID is required.");
    }

    const db = await openDatabase();

    return new Promise((resolve, reject) => {
        const transaction = db.transaction(MEMBERSHIP_STORE, "readwrite");

        transaction.objectStore(MEMBERSHIP_STORE).put({
            ...record,
            syncStatus: record.syncStatus || "pending",
            createdAt: record.createdAt || new Date().toISOString()
        });

        transaction.oncomplete = () => {
            db.close();
            resolve();
        };

        transaction.onerror = () => {
            const error = transaction.error;
            db.close();
            reject(error);
        };

        transaction.onabort = () => {
            const error = transaction.error;
            db.close();
            reject(error || new Error("Saving request failed."));
        };
    });
}

async function getAllRequests() {
    const db = await openDatabase();

    return new Promise((resolve, reject) => {
        const transaction = db.transaction(MEMBERSHIP_STORE, "readonly");
        const request = transaction.objectStore(MEMBERSHIP_STORE).getAll();

        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);

        transaction.oncomplete = () => db.close();
        transaction.onerror = () => {
            db.close();
            reject(transaction.error);
        };
    });
}

async function getRequest(id) {
    const records = await getAllRequests();
    return records.find(record => record.id === id);
}

async function countPending() {
    const records = await getAllRequests();

    return records.filter(record => record.syncStatus === "pending").length;
}

async function markSynced(id, serverId, qrToken = null) {
    const record = await getRequest(id);
    if (!record) return;

    await saveRequest({
        ...record,
        syncStatus: "synced",
        serverId,
        ...(qrToken ? { qr_token: qrToken } : {}),
        syncedAt: new Date().toISOString()
    });
}

let membershipSyncing = false;

async function syncPending() {
    if (!navigator.onLine || membershipSyncing) return;

    membershipSyncing = true;

    try {
        const records = await getAllRequests();

        for (const record of records) {
            if (!navigator.onLine) break;
            if (record.syncStatus !== "pending") continue;

            try {
                const response = await fetch(
                    "/312-mulong-midtermproject/backend/create_membership.php",
                    {
                        method: "POST",
                        credentials: "same-origin",
                        headers: {
                            "Content-Type": "application/json"
                        },
                        body: JSON.stringify({
                            ...record,
                            offline_id: record.id
                        })
                    }
                );

                let result;

                try {
                    result = await response.json();
                } catch {
                    throw new Error("The server returned an invalid response.");
                }

                if (!response.ok || !result.success) {
                    throw new Error(
                        result.message || "Server rejected the request."
                    );
                }

                if (!result.member_id || !result.qr_token) {
                    throw new Error(
                        "The server did not return the member ID and QR token."
                    );
                }

                await markSynced(
                    record.id,
                    result.member_id,
                    result.qr_token
                );
            } catch (error) {
                console.error(
                    "Membership sync failed:",
                    record.id,
                    error
                );
                break;
            }
        }
    } catch (error) {
        console.error("Could not read offline membership queue:", error);
    } finally {
        membershipSyncing = false;
        window.dispatchEvent(
            new CustomEvent("membership-sync-updated")
        );
    }
}

window.MembershipOffline = {
    saveRequest,
    getAllRequests,
    getRequest,
    countPending,
    markSynced,
    syncPending
};

/* ---------------- Workout history and sync queue ---------------- */

async function saveWorkout(record) {
    if (!record || !record.id) {
        throw new Error("A workout ID is required.");
    }

    const workout = {
        ...record,
        name: String(record.name || "Workout"),
        durationSeconds: Math.max(
            0,
            Math.round(Number(record.durationSeconds) || 0)
        ),
        finishedAt: record.finishedAt || new Date().toISOString(),
        syncStatus: record.syncStatus || "pending",
        createdAt: record.createdAt || new Date().toISOString()
    };

    const db = await openDatabase();

    return new Promise((resolve, reject) => {
        const transaction = db.transaction(WORKOUT_STORE, "readwrite");

        transaction.objectStore(WORKOUT_STORE).put(workout);

        transaction.oncomplete = () => {
            db.close();
            window.dispatchEvent(
                new CustomEvent("workout-history-updated")
            );
            resolve(workout);
        };

        transaction.onerror = () => {
            const error = transaction.error;
            db.close();
            reject(error || new Error("Could not save the workout."));
        };

        transaction.onabort = () => {
            const error = transaction.error;
            db.close();
            reject(error || new Error("Saving the workout was cancelled."));
        };
    });
}

async function getAllWorkouts() {
    const db = await openDatabase();

    return new Promise((resolve, reject) => {
        const transaction = db.transaction(WORKOUT_STORE, "readonly");
        const request = transaction.objectStore(WORKOUT_STORE).getAll();

        request.onsuccess = () => {
            const workouts = request.result || [];
            workouts.sort(
                (a, b) => new Date(b.finishedAt) - new Date(a.finishedAt)
            );
            resolve(workouts);
        };

        request.onerror = () => reject(request.error);

        transaction.oncomplete = () => db.close();
        transaction.onerror = () => {
            db.close();
            reject(transaction.error);
        };
    });
}

async function getWorkout(id) {
    const db = await openDatabase();

    return new Promise((resolve, reject) => {
        const transaction = db.transaction(WORKOUT_STORE, "readonly");
        const request = transaction.objectStore(WORKOUT_STORE).get(id);

        request.onsuccess = () => resolve(request.result || null);
        request.onerror = () => reject(request.error);

        transaction.oncomplete = () => db.close();
        transaction.onerror = () => {
            db.close();
            reject(transaction.error);
        };
    });
}

async function getPendingWorkouts() {
    const workouts = await getAllWorkouts();

    return workouts.filter(workout => workout.syncStatus === "pending");
}

async function countPendingWorkouts() {
    return (await getPendingWorkouts()).length;
}

async function updateWorkout(id, changes) {
    const existing = await getWorkout(id);
    if (!existing) return null;

    const updated = { ...existing, ...changes };
    await saveWorkout(updated);
    return updated;
}

async function markWorkoutSynced(id, serverId) {
    return updateWorkout(id, {
        syncStatus: "synced",
        serverId: serverId || null,
        syncedAt: new Date().toISOString(),
        lastSyncError: null
    });
}

async function markWorkoutSyncError(id, message) {
    return updateWorkout(id, {
        syncStatus: "pending",
        lastSyncError: String(message || "Synchronization failed."),
        lastSyncAttemptAt: new Date().toISOString()
    });
}

async function removeWorkout(id) {
    const db = await openDatabase();

    return new Promise((resolve, reject) => {
        const transaction = db.transaction(WORKOUT_STORE, "readwrite");

        transaction.objectStore(WORKOUT_STORE).delete(id);

        transaction.oncomplete = () => {
            db.close();
            window.dispatchEvent(
                new CustomEvent("workout-history-updated")
            );
            resolve(true);
        };

        transaction.onerror = () => {
            const error = transaction.error;
            db.close();
            reject(error);
        };
    });
}

async function clearWorkouts() {
    const db = await openDatabase();

    return new Promise((resolve, reject) => {
        const transaction = db.transaction(WORKOUT_STORE, "readwrite");
        transaction.objectStore(WORKOUT_STORE).clear();

        transaction.oncomplete = () => {
            db.close();
            window.dispatchEvent(
                new CustomEvent("workout-history-updated")
            );
            resolve();
        };

        transaction.onerror = () => {
            const error = transaction.error;
            db.close();
            reject(error);
        };
    });
}

window.WorkoutOffline = {
    saveWorkout,
    getAllWorkouts,
    getWorkout,
    getPendingWorkouts,
    countPendingWorkouts,
    updateWorkout,
    markWorkoutSynced,
    markWorkoutSyncError,
    removeWorkout,
    clearWorkouts
};

/* Retry membership synchronization when connectivity returns. */
window.addEventListener("online", syncPending);

window.addEventListener("pageshow", () => {
    if (navigator.onLine) syncPending();
});
