document.addEventListener("DOMContentLoaded", () => {
    const modal = document.getElementById("membershipModal");
    const form = document.getElementById("membershipForm");
    const planInput = document.getElementById("membership_type");
    const planDisplay = document.getElementById("membership_plan_display");
    const startDate = document.getElementById("starting_date");
    const expirationDate = document.getElementById("expiration_date");
    const message = document.getElementById("formMessage");
    const submitButton = document.getElementById("submitMembership");
    const closeButton = document.getElementById("closeModal");

    if (
        !modal || !form || !planInput || !planDisplay ||
        !startDate || !expirationDate || !message ||
        !submitButton || !closeButton
    ) {
        return;
    }

    document.querySelectorAll(".toggle-password").forEach(button => {
        button.addEventListener("click", () => {
            const input = document.getElementById(button.dataset.target);

            if (!input) return;

            const isPassword = input.type === "password";

            input.type = isPassword ? "text" : "password";
            button.textContent = isPassword ? "Hide" : "Show";
        });
    });

    const planDetails = {
        Promo: "Promo — ₱1,500/Month",
        Regular: "Regular — ₱1,750/Month",
        Premium: "Premium — ₱2,500/Month"
    };

    const allowedPlans = ["Promo", "Regular", "Premium"];

    function localDateString(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, "0");
        const day = String(date.getDate()).padStart(2, "0");

        return `${year}-${month}-${day}`;
    }

    function addOneMonth(dateString) {
        if (!dateString) return "";

        const [year, month, day] = dateString.split("-").map(Number);

        const nextMonthDate = new Date(year, month, 1);

        const lastDay = new Date(
            nextMonthDate.getFullYear(),
            nextMonthDate.getMonth() + 1,
            0
        ).getDate();

        return localDateString(
            new Date(
                nextMonthDate.getFullYear(),
                nextMonthDate.getMonth(),
                Math.min(day, lastDay)
            )
        );
    }

    let lastFocused = null;

    function resetDates() {
        startDate.min = localDateString(new Date());

        if (!startDate.value) {
            startDate.value = localDateString(new Date());
        }

        expirationDate.value = addOneMonth(startDate.value);
    }

    function openModal(plan) {
        if (!allowedPlans.includes(plan)) {
            message.textContent = "Invalid membership plan.";
            message.className = "error";
            return;
        }

        planInput.value = plan;
        planDisplay.value = planDetails[plan];

        message.textContent = "";
        message.className = "";

        startDate.value = localDateString(new Date());
        resetDates();

        lastFocused = document.activeElement;

        modal.hidden = false;
        document.body.classList.add("modal-open");

        const nameField = document.getElementById("full_name");

        if (nameField) {
            nameField.focus();
        }
    }

    function closeModal() {
        modal.hidden = true;
        document.body.classList.remove("modal-open");

        if (lastFocused) {
            lastFocused.focus();
            lastFocused = null;
        }
    }

    const DB_NAME = "GymTrackOffline";
    const STORE_NAME = "pendingMemberships";
    const DB_VERSION = 6;

    let databasePromise = null;

    function openOfflineDB() {
        if (databasePromise) {
            return databasePromise;
        }

        databasePromise = new Promise((resolve, reject) => {
            if (!("indexedDB" in window)) {
                reject(new Error("IndexedDB is not supported."));
                return;
            }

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
                if (!db.objectStoreNames.contains("membershipRequests")) {
                    db.createObjectStore("membershipRequests", {
                        keyPath: "id"
                    });
                }

                // Workout sessions
                let workoutStore;

                if (!db.objectStoreNames.contains("workoutSessions")) {
                    workoutStore = db.createObjectStore("workoutSessions", {
                        keyPath: "id"
                    });
                } else {
                    workoutStore = request.transaction.objectStore(
                        "workoutSessions"
                    );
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
                    databasePromise = null;
                };

                resolve(db);
            };

            request.onerror = () => {
                reject(request.error);
            };

            request.onblocked = () => {
                console.error("Offline database upgrade is blocked.");
            };

        }).catch(error => {
            databasePromise = null;
            throw error;
        });

        return databasePromise;
    }

    async function saveOfflineMembership(data) {
        const db = await openOfflineDB();

        return new Promise((resolve, reject) => {
            const transaction = db.transaction(
                STORE_NAME,
                "readwrite"
            );

            transaction.objectStore(STORE_NAME).put(data);

            transaction.oncomplete = () => resolve();

            transaction.onerror = () => {
                reject(transaction.error);
            };

            transaction.onabort = () => {
                reject(
                    transaction.error ||
                    new Error("Could not save membership offline.")
                );
            };
        });
    }

    async function getPendingMemberships() {
        const db = await openOfflineDB();

        return new Promise((resolve, reject) => {
            const transaction = db.transaction(
                STORE_NAME,
                "readonly"
            );

            const request = transaction
                .objectStore(STORE_NAME)
                .getAll();

            request.onsuccess = () => {
                resolve(request.result);
            };

            request.onerror = () => {
                reject(request.error);
            };

            transaction.onabort = () => {
                reject(
                    transaction.error ||
                    new Error("Could not read offline memberships.")
                );
            };
        });
    }

    async function removePendingMembership(offlineId) {
        const db = await openOfflineDB();

        return new Promise((resolve, reject) => {
            const transaction = db.transaction(
                STORE_NAME,
                "readwrite"
            );

            transaction.objectStore(STORE_NAME).delete(offlineId);

            transaction.oncomplete = () => resolve();

            transaction.onerror = () => {
                reject(transaction.error);
            };

            transaction.onabort = () => {
                reject(
                    transaction.error ||
                    new Error("Could not update offline storage.")
                );
            };
        });
    }

    function createOfflineId() {
        if (window.crypto?.randomUUID) {
            return window.crypto.randomUUID();
        }

        return `membership-${Date.now()}-${Math.random()
            .toString(36)
            .slice(2)}`;
    }

    async function updatePendingCount() {
        const status = document.getElementById("offline-status");

        if (!status) return;

        try {
            const memberships = await getPendingMemberships();

            const pendingCount = memberships.filter(
                membership =>
                    membership.syncStatus === "pending" ||
                    !membership.syncStatus
            ).length;

            status.textContent = navigator.onLine
                ? `Online · ${pendingCount} pending membership(s)`
                : `Offline · ${pendingCount} pending membership(s)`;
        } catch (error) {
            console.error(
                "Could not read pending memberships:",
                error
            );

            status.textContent = navigator.onLine
                ? "Online · Offline storage unavailable"
                : "Offline · Unable to access offline storage";
        }
    }

    function getClientId() {
        let clientId = localStorage.getItem("gymtrack_client_id");

        if (!clientId) {
            clientId = window.crypto?.randomUUID
                ? window.crypto.randomUUID()
                : Array.from(
                    { length: 32 },
                    () => Math.floor(Math.random() * 16).toString(16)
                ).join("");

            localStorage.setItem("gymtrack_client_id", clientId);
        }

        return clientId;
    }

    function getClientName() {
        return (
            localStorage.getItem("gymtrack_client_name") ||
            "Unnamed Client"
        );
    }

    async function reportPendingMemberships() {
        if (!navigator.onLine) {
            console.log("Offline: queue report will be sent when connection returns.");
            return;
        }

        const clientId = getClientId();
        const clientName = getClientName();

        let jsCount = null;
        let dbCount = null;

        try {
            const memberships = await getPendingMemberships();

            jsCount = memberships.filter(
                membership =>
                    membership.syncStatus === "pending" ||
                    !membership.syncStatus
            ).length;
        } catch (error) {
            console.error("Could not count pending memberships:", error);
            return;
        }

        if (
            window.MembershipOffline &&
            typeof window.MembershipOffline.countPending === "function"
        ) {
            try {
                dbCount = await window.MembershipOffline.countPending();
            } catch (error) {
                console.error("Could not count membershipRequests:", error);
            }
        }

        try {
            const response = await fetch(
                "/backend/report_pending_memberships.php",
                {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        "Accept": "application/json"
                    },
                    body: JSON.stringify({
                        client_id: clientId,
                        client_name: clientName,
                        pending_memberships_js: jsCount,
                        pending_memberships_db: dbCount
                    })
                }
            );

            const responseText = await response.text();
            let result;

            try {
                result = JSON.parse(responseText);
            } catch {
                throw new Error(
                    `Invalid JSON from reporting endpoint: ${responseText}`
                );
            }

            if (!response.ok || result.success !== true) {
                throw new Error(
                    result.message || `HTTP ${response.status}`
                );
            }

            console.log("Membership queue report saved:", {
                clientId,
                clientName,
                jsCount,
                dbCount
            });
        } catch (error) {
            console.error("Could not report membership queue:", error);
        }
    }

    let isSyncing = false;

    async function syncMemberships() {
        if (!navigator.onLine || isSyncing) return;

        isSyncing = true;

        try {
            const pending = await getPendingMemberships();

            for (const membership of pending) {
                if (!navigator.onLine) break;

                if (!membership.offline_id) {
                    console.error(
                        "Cannot sync membership: missing offline_id.",
                        membership
                    );

                    continue;
                }

                try {
                    const result = await api.post(
                        "create_membership.php",
                        membership
                    );

                    if (
                        !result ||
                        result.success !== true ||
                        !Number.isFinite(Number(result.member_id)) ||
                        Number(result.member_id) <= 0
                    ) {
                        throw new Error(
                            "Server did not confirm the membership was saved."
                        );
                    }

                    await removePendingMembership(
                        membership.offline_id
                    );

                    console.log(
                        "Membership synchronized:",
                        membership.offline_id,
                        "Member ID:",
                        result.member_id
                    );
                } catch (error) {
                    console.error(
                        "Membership sync failed; record remains queued:",
                        membership.offline_id,
                        error
                    );

                    break;
                }
            }
        } catch (error) {
            console.error(
                "Could not synchronize memberships:",
                error
            );
        } finally {
            isSyncing = false;

            await updatePendingCount();
            await reportPendingMemberships();
        }
    }

    document.querySelectorAll(".avail-btn").forEach(button => {
        button.addEventListener("click", () => {
            openModal(button.dataset.plan);
        });
    });

    closeButton.addEventListener("click", closeModal);

    modal.addEventListener("click", event => {
        if (event.target === modal) {
            closeModal();
        }
    });

    document.addEventListener("keydown", event => {
        if (event.key === "Escape" && !modal.hidden) {
            closeModal();
        }
    });

    startDate.addEventListener("change", () => {
        expirationDate.value = addOneMonth(startDate.value);
    });

    form.addEventListener("submit", async event => {
        event.preventDefault();

        message.textContent = "";
        message.className = "";

        if (!form.reportValidity()) return;

        const password = form.elements["password"].value;
        const confirmPassword = form.elements["confirm_password"].value;

        if (password !== confirmPassword) {
            message.textContent = "Passwords do not match.";
            message.className = "error";
            return;
        }

        if (!allowedPlans.includes(planInput.value)) {
            message.textContent = "Please select a membership plan.";
            message.className = "error";
            return;
        }

        const currentDate = localDateString(new Date());

        if (startDate.value < currentDate) {
            message.textContent = "The start date cannot be in the past.";
            message.className = "error";
            return;
        }

        expirationDate.value = addOneMonth(startDate.value);

        const data = Object.fromEntries(
            new FormData(form).entries()
        );

        const requestData = {
            ...data,
            offline_id: createOfflineId(),
            syncStatus: "pending"
        };

        submitButton.disabled = true;
        submitButton.textContent = "Saving...";

        try {
            if (!navigator.onLine) {
                await saveOfflineMembership(requestData);

                await updatePendingCount();
                await reportPendingMemberships();

                message.textContent =
                    "Membership saved on this device. It will sync when you're online.";

                message.className = "success";

                if (typeof showToast === "function") {
                    showToast("Membership saved offline");
                }

                form.reset();
                planDisplay.value = "";
                planInput.value = "";
                resetDates();

                await updatePendingCount();

                setTimeout(() => {
                    closeModal();
                    message.textContent = "";
                }, 2500);

                return;
            }

            try {
                const result = await api.post(
                    "create_membership.php",
                    requestData
                );

                if (
                    !result ||
                    result.success !== true ||
                    !Number.isFinite(Number(result.member_id)) ||
                    Number(result.member_id) <= 0
                ) {
                    throw new Error(
                        result?.message ||
                        "The server did not confirm the membership registration."
                    );
                }

                message.textContent =
                    result.message ||
                    "Membership registered successfully.";

                message.className = "success";

                if (typeof showToast === "function") {
                    showToast("Membership registered");
                }

                form.reset();
                planDisplay.value = "";
                planInput.value = "";
                resetDates();

                await updatePendingCount();
                await reportPendingMemberships();

                setTimeout(() => {
                    closeModal();
                    message.textContent = "";
                }, 2500);
            } catch (error) {
                const networkFailure =
                    !navigator.onLine ||
                    /failed to fetch|networkerror|network request failed|load failed|fetch failed/i
                        .test(error.message || "");

                if (!networkFailure) {
                    throw error;
                }

                await saveOfflineMembership(requestData);

                message.textContent =
                    "The server could not be reached. Membership saved on this device and waiting to sync.";

                message.className = "success";

                if (typeof showToast === "function") {
                    showToast("Membership saved offline");
                }

                form.reset();
                planDisplay.value = "";
                planInput.value = "";
                resetDates();

                await updatePendingCount();
                await reportPendingMemberships();

                setTimeout(() => {
                    closeModal();
                    message.textContent = "";
                }, 2500);
            }
        } catch (error) {
            console.error("Membership registration error:", error);

            message.textContent =
                error.message ||
                "Could not save membership. Please try again.";

            message.className = "error";

            if (typeof showToast === "function") {
                showToast(
                    error.message || "Could not save membership.",
                    "error"
                );
            }
        } finally {
            submitButton.disabled = false;
            submitButton.textContent = "Register Membership";
        }
    });

    window.addEventListener("online", async () => {
        await updatePendingCount();
        await syncMemberships();
        await reportPendingMemberships();
    });

    window.addEventListener("offline", () => {
        updatePendingCount();
    });

    document.addEventListener("visibilitychange", () => {
        if (!document.hidden && navigator.onLine) {
            syncMemberships();
        }

        updatePendingCount();
    });

    resetDates();
    updatePendingCount();
    reportPendingMemberships();

    if (navigator.onLine) {
        syncMemberships();
    }
});
