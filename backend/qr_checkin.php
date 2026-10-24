<?php
header("Content-Type: text/html; charset=UTF-8");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#171717">
    <title>GymTrack QR Check-in</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f3f4f6;
            color: #111827;
            margin: 0;
            padding: 20px;
        }

        .container {
            max-width: 500px;
            width: 100%;
            margin: 30px auto;
            background: white;
            padding: 24px;
            border-radius: 14px;
            box-shadow: 0 4px 15px #00000012;
        }

        h1,
        p {
            text-align: center;
        }

        h1 {
            font-size: 26px;
            margin-top: 0;
        }

        .description {
            color: #4b5563;
            line-height: 1.5;
        }

        .section {
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid #e5e7eb;
        }

        .section h2 {
            font-size: 18px;
            margin: 0 0 12px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }

        input[type="text"] {
            display: block;
            width: 100%;
            padding: 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 16px;
            margin-bottom: 10px;
        }

        input[type="text"]:focus {
            outline: 2px solid #166534;
            outline-offset: 1px;
        }

        button {
            padding: 12px 16px;
            border: 0;
            border-radius: 8px;
            cursor: pointer;
            margin: 5px 0;
            width: 100%;
            font-size: 16px;
            font-weight: 600;
        }

        button:disabled {
            cursor: not-allowed;
            opacity: 0.6;
        }

        #startButton,
        #manualCheckinButton {
            background: #166534;
            color: white;
        }

        #stopButton {
            background: #e5e7eb;
            color: #111827;
        }

        #reader {
            width: 100%;
            margin-top: 20px;
            overflow: hidden;
        }

        #result {
            padding: 14px;
            border-radius: 8px;
            margin-top: 16px;
            overflow-wrap: anywhere;
            text-align: center;
            line-height: 1.5;
            background: #f3f4f6;
            color: #374151;
        }

        .success {
            background: #dcfce7 !important;
            color: #166534 !important;
        }

        .error {
            background: #fee2e2 !important;
            color: #991b1b !important;
        }

        #pendingCount {
            text-align: center;
            font-size: 14px;
            color: #4b5563;
            margin-top: 12px;
        }

        .help-text {
            font-size: 13px;
            line-height: 1.5;
            color: #6b7280;
            text-align: left;
        }

        @media (max-width: 480px) {
            body {
                padding: 12px;
            }

            .container {
                margin: 12px auto;
                padding: 18px;
            }

            h1 {
                font-size: 23px;
            }
        }
    </style>
</head>

<body>

<div class="container">
    <h1>GymTrack QR Check-in</h1>

    <p class="description">
        Scan your member QR code or enter your QR token manually
        to record your check-in.
    </p>

    <div id="result" role="status" aria-live="polite">
        Ready to check in.
    </div>

    <div class="section">
        <h2>Scan QR Code</h2>

        <button type="button" id="startButton">
            Start Camera
        </button>

        <button type="button" id="stopButton" disabled>
            Stop Camera
        </button>

        <div id="reader"></div>
    </div>

    <div class="section">
        <h2>Enter QR Token Manually</h2>

        <form id="manualForm">
            <label for="manualTokenInput">
                Member QR Token
            </label>

            <input
                type="text"
                id="manualTokenInput"
                name="qr_token"
                placeholder="Enter the 64-character QR token"
                maxlength="64"
                autocomplete="off"
                autocapitalize="off"
                spellcheck="false"
                required
            >

            <button
                type="submit"
                id="manualCheckinButton"
            >
                Check In
            </button>
        </form>

        <p class="help-text">
            If the internet connection is unavailable, the check-in
            will be saved on this device and retried when the connection
            returns. The member ID is saved after the server confirms
            the check-in.
        </p>
    </div>

    <div id="pendingCount" aria-live="polite">
        Pending check-ins: 0
    </div>
</div>

<!-- QR scanner library -->
<script src="https://unpkg.com/html5-qrcode"></script>

<script>
"use strict";

/*
 * API endpoint.
 * This assumes qr_checkin_api.php is in the same directory
 * as qr_checkin.php.
 */
const API_URL = "qr_checkin_api.php";

/*
 * IndexedDB stores check-ins made while the server is unavailable.
 * This is separate from the localStorage member ID.
 */
const DB_NAME = "GymTrackPendingCheckins";
const DB_VERSION = 1;
const STORE_NAME = "pendingCheckins";

const MEMBER_ID_KEY = "gymtrack:lastCheckedInMemberId";

const startButton = document.getElementById("startButton");
const stopButton = document.getElementById("stopButton");
const result = document.getElementById("result");
const manualForm = document.getElementById("manualForm");
const manualTokenInput = document.getElementById("manualTokenInput");
const manualCheckinButton =
    document.getElementById("manualCheckinButton");
const pendingCount = document.getElementById("pendingCount");

let scanner = null;
let processing = false;
let syncingPendingCheckins = false;

/* ------------------------------
   General helpers
------------------------------ */

function showResult(message, success) {
    result.textContent = message;
    result.className = success ? "success" : "error";
}

function createRequestId() {
    if (
        window.crypto &&
        typeof window.crypto.randomUUID === "function"
    ) {
        return window.crypto.randomUUID();
    }

    return "checkin-" +
        Date.now() +
        "-" +
        Math.random().toString(16).slice(2);
}

function isValidToken(token) {
    return typeof token === "string" &&
        /^[a-f0-9]{64}$/i.test(token);
}

function saveMemberId(memberId) {
    if (
        memberId === null ||
        memberId === undefined ||
        String(memberId).trim() === "" ||
        !Number.isInteger(Number(memberId)) ||
        Number(memberId) <= 0
    ) {
        console.warn(
            "The check-in response did not contain a valid member ID.",
            memberId
        );

        return false;
    }

    const id = String(Number(memberId));

    localStorage.setItem(MEMBER_ID_KEY, id);

    console.log("API member ID:", memberId);

    console.log(
        "Saved ID immediately:",
        localStorage.getItem(MEMBER_ID_KEY)
    );

    return true;
}

async function readResponseJson(response) {
    try {
        return await response.json();
    } catch (error) {
        console.error("Could not parse API response as JSON.", error);
        return {};
    }
}

/* ------------------------------
   IndexedDB
------------------------------ */

function openCheckinDatabase() {
    return new Promise((resolve, reject) => {
        if (!("indexedDB" in window)) {
            reject(new Error("IndexedDB is not supported."));
            return;
        }

        const request = indexedDB.open(DB_NAME, DB_VERSION);

        request.onupgradeneeded = function (event) {
            const database = event.target.result;

            if (!database.objectStoreNames.contains(STORE_NAME)) {
                database.createObjectStore(STORE_NAME, {
                    keyPath: "request_id"
                });
            }
        };

        request.onsuccess = function () {
            resolve(request.result);
        };

        request.onerror = function () {
            reject(
                request.error ||
                new Error("Could not open the check-in database.")
            );
        };
    });
}

async function savePendingCheckin(requestId, token) {
    const database = await openCheckinDatabase();

    try {
        await new Promise((resolve, reject) => {
            const transaction = database.transaction(
                STORE_NAME,
                "readwrite"
            );

            const store = transaction.objectStore(STORE_NAME);

            store.put({
                request_id: requestId,
                qr_token: token,
                created_at: new Date().toISOString()
            });

            transaction.oncomplete = resolve;

            transaction.onerror = function () {
                reject(
                    transaction.error ||
                    new Error("Could not save the pending check-in.")
                );
            };

            transaction.onabort = function () {
                reject(
                    transaction.error ||
                    new Error("Saving the pending check-in was aborted.")
                );
            };
        });
    } finally {
        database.close();
    }

    await updatePendingCount();
}

async function getPendingCheckins() {
    const database = await openCheckinDatabase();

    try {
        return await new Promise((resolve, reject) => {
            const transaction = database.transaction(
                STORE_NAME,
                "readonly"
            );

            const store = transaction.objectStore(STORE_NAME);
            const request = store.getAll();

            request.onsuccess = function () {
                resolve(request.result || []);
            };

            request.onerror = function () {
                reject(
                    request.error ||
                    new Error("Could not retrieve pending check-ins.")
                );
            };
        });
    } finally {
        database.close();
    }
}

async function deletePendingCheckin(requestId) {
    const database = await openCheckinDatabase();

    try {
        await new Promise((resolve, reject) => {
            const transaction = database.transaction(
                STORE_NAME,
                "readwrite"
            );

            transaction.objectStore(STORE_NAME).delete(requestId);

            transaction.oncomplete = resolve;

            transaction.onerror = function () {
                reject(
                    transaction.error ||
                    new Error("Could not remove the pending check-in.")
                );
            };

            transaction.onabort = function () {
                reject(
                    transaction.error ||
                    new Error("Removing the pending check-in was aborted.")
                );
            };
        });
    } finally {
        database.close();
    }

    await updatePendingCount();
}

async function updatePendingCount() {
    try {
        const records = await getPendingCheckins();

        pendingCount.textContent =
            "Pending check-ins: " + records.length;
    } catch (error) {
        console.error("Could not update the pending count.", error);

        pendingCount.textContent =
            "Pending check-ins: unavailable";
    }
}

/* ------------------------------
   Send a check-in to the server
------------------------------ */

async function sendCheckin(token, requestId) {
    const response = await fetch(API_URL, {
        method: "POST",
        credentials: "same-origin",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({
            qr_token: token,
            request_id: requestId,
            interactive_checkin: true
        })
    });

    const data = await readResponseJson(response);

    return {
        response: response,
        data: data
    };
}

/* ------------------------------
   Manual and camera check-in
------------------------------ */

async function handleScan(decodedText) {
    if (processing) {
        return;
    }

    const token = String(decodedText || "").trim();

    if (!isValidToken(token)) {
        showResult(
            "This is not a valid GymTrack member QR token.",
            false
        );
        return;
    }

    processing = true;
    manualCheckinButton.disabled = true;
    startButton.disabled = true;

    const requestId = createRequestId();

    try {
        /*
         * If the browser is already offline, save the check-in locally.
         */
        if (!navigator.onLine) {
            await savePendingCheckin(requestId, token);

            showResult(
                "You are offline. Check-in saved on this device and " +
                "will be retried when the connection returns.",
                false
            );

            return;
        }

        let response;
        let data;

        try {
            const resultFromServer = await sendCheckin(
                token,
                requestId
            );

            response = resultFromServer.response;
            data = resultFromServer.data;
        } catch (networkError) {
            /*
             * The request could not reach the server.
             * Save it so it can be retried later.
             */
            console.warn(
                "Check-in request failed. Saving it for retry.",
                networkError
            );

            await savePendingCheckin(requestId, token);

            showResult(
                "Could not contact the server. Check-in saved locally " +
                "and will be retried when the connection returns.",
                false
            );

            return;
        }

        /*
         * Successful server confirmation.
         */
        if (response.ok && data.success) {
            if (data.member_id != null) {
                saveMemberId(data.member_id);
            } else {
                console.warn(
                    "Check-in succeeded, but the API did not return " +
                    "a member ID.",
                    data
                );
            }

            showResult(
                "Check-in confirmed! Welcome, " +
                (data.member_name || "member") +
                ". Time: " +
                (data.time_in || "recorded"),
                true
            );

            manualTokenInput.value = "";

            await updatePendingCount();

            /*
             * Retry any older queued check-ins after the current
             * check-in has succeeded.
             */
            syncPendingCheckins();

            return;
        }

        /*
         * A server error may be temporary, so queue the request.
         */
        if (response.status >= 500) {
            await savePendingCheckin(requestId, token);

            showResult(
                "Server error. Check-in saved locally and will be retried.",
                false
            );

            return;
        }

        /*
         * A client error, such as an invalid or expired token,
         * should not be retried indefinitely.
         */
        showResult(
            data.message || "Check-in failed. Please check the QR token.",
            false
        );

    } catch (error) {
        console.error("Check-in processing error:", error);

        showResult(
            "Could not complete the check-in. Please try again.",
            false
        );

    } finally {
        processing = false;
        manualCheckinButton.disabled = false;
        startButton.disabled = false;
    }
}

/* ------------------------------
   Manual token form
------------------------------ */

manualForm.addEventListener("submit", async function (event) {
    event.preventDefault();

    const token = manualTokenInput.value.trim();

    if (!isValidToken(token)) {
        showResult(
            "Enter a valid 64-character member QR token.",
            false
        );
        return;
    }

    await handleScan(token);
});

/* ------------------------------
   Retry pending check-ins
------------------------------ */

async function syncPendingCheckins() {
    if (
        syncingPendingCheckins ||
        !navigator.onLine
    ) {
        return;
    }

    syncingPendingCheckins = true;

    try {
        const records = await getPendingCheckins();

        if (records.length === 0) {
            await updatePendingCount();
            return;
        }

        for (const record of records) {
            /*
             * If connectivity drops during synchronization,
             * stop and leave remaining records in IndexedDB.
             */
            if (!navigator.onLine) {
                break;
            }

            try {
                const response = await fetch(API_URL, {
                    method: "POST",
                    credentials: "same-origin",
                    headers: {
                        "Content-Type": "application/json"
                    },
                    body: JSON.stringify({
                        qr_token: record.qr_token,
                        request_id: record.request_id,
                        interactive_checkin: true
                    })
                });

                const data = await readResponseJson(response);

                if (response.ok && data.success) {
                    /*
                     * Save the actual member ID returned by the API.
                     */
                    if (data.member_id != null) {
                        saveMemberId(data.member_id);
                    } else {
                        console.warn(
                            "Queued check-in succeeded, but the API " +
                            "did not return a member ID.",
                            data
                        );
                    }

                    await deletePendingCheckin(record.request_id);

                    console.log(
                        "Pending check-in synced:",
                        record.request_id
                    );

                } else if (
                    response.status >= 400 &&
                    response.status < 500
                ) {
                    /*
                     * Permanent client errors should not be retried
                     * endlessly, for example an invalid token.
                     */
                    console.error(
                        "Queued check-in rejected by the server:",
                        data.message || response.status,
                        record.request_id
                    );

                    await deletePendingCheckin(record.request_id);

                } else {
                    /*
                     * Keep records when the server returns a 5xx
                     * error so they can be retried later.
                     */
                    console.warn(
                        "Server error while syncing a pending check-in.",
                        response.status
                    );

                    break;
                }

            } catch (error) {
                /*
                 * Keep the record if a network error occurs.
                 */
                console.warn(
                    "Could not sync pending check-in. It remains queued.",
                    record.request_id,
                    error
                );

                break;
            }
        }

        await updatePendingCount();

    } catch (error) {
        console.error("Pending check-in synchronization failed.", error);

    } finally {
        syncingPendingCheckins = false;
    }
}

/* ------------------------------
   Camera controls
------------------------------ */

startButton.addEventListener("click", async function () {
    if (scanner) {
        return;
    }

    if (typeof Html5Qrcode === "undefined") {
        showResult(
            "The QR scanner library could not load. Use manual token entry.",
            false
        );
        return;
    }

    try {
        scanner = new Html5Qrcode("reader");

        await scanner.start(
            { facingMode: "environment" },
            {
                fps: 10,
                qrbox: {
                    width: 220,
                    height: 220
                }
            },
            handleScan,
            function () {
                // Ignore individual frames that do not contain a QR code.
            }
        );

        startButton.disabled = true;
        stopButton.disabled = false;

        showResult(
            "Camera started. Point it at a member QR code.",
            true
        );

    } catch (error) {
        console.error("Could not start the camera.", error);

        if (scanner) {
            try {
                await scanner.clear();
            } catch (clearError) {
                console.error(clearError);
            }
        }

        scanner = null;
        startButton.disabled = false;
        stopButton.disabled = true;

        showResult(
            "Could not start the camera. Allow camera access and use " +
            "HTTPS or localhost. You can also enter the token manually.",
            false
        );
    }
});

stopButton.addEventListener("click", async function () {
    if (!scanner) {
        return;
    }

    try {
        if (scanner.isScanning) {
            await scanner.stop();
        }

        await scanner.clear();

    } catch (error) {
        console.error("Error stopping the camera.", error);

    } finally {
        scanner = null;
        startButton.disabled = false;
        stopButton.disabled = true;

        showResult("Camera stopped.", true);
    }
});

/* ------------------------------
   Online/offline events
------------------------------ */

window.addEventListener("online", function () {
    showResult(
        "Connection restored. Syncing pending check-ins...",
        true
    );

    syncPendingCheckins();
});

window.addEventListener("offline", function () {
    showResult(
        "You are offline. New check-ins will be saved on this device.",
        false
    );
});

/* ------------------------------
   Initialize page
------------------------------ */

document.addEventListener("DOMContentLoaded", function () {
    updatePendingCount();

    if (navigator.onLine) {
        syncPendingCheckins();
    }
});
</script>

</body>
</html>