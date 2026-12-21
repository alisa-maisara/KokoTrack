const ACTION_URL = "teacher-verification-action.php";
const DETAILS_URL = "teacher-verification-details.php";

let currentMatrixNumber = null;
let rejectionCallback = null;

document.addEventListener("DOMContentLoaded", function () {
    // Force close and disable pointer-events for all modals on initialization
    closeAllModals();

    const searchInput = document.getElementById("searchStudent") || document.getElementById("studentSearch");
    const statusFilter = document.getElementById("statusFilter");

    function filterTable() {
        const searchValue = searchInput ? searchInput.value.toLowerCase().trim() : "";
        const selectedStatus = statusFilter ? statusFilter.value.toLowerCase() : "all";
        const rows = document.querySelectorAll(".student-table tbody tr");
        let visibleCount = 0;

        rows.forEach(function (row) {
            const text = row.textContent.toLowerCase();
            const statusElement = row.querySelector(".status-pill");
            const rowStatus = statusElement ? statusElement.textContent.trim().toLowerCase() : "";

            const matchesSearch = text.includes(searchValue);
            const matchesStatus = (selectedStatus === "all") || (rowStatus === selectedStatus);

            if (matchesSearch && matchesStatus) {
                row.style.display = "";
                visibleCount++;
            } else {
                row.style.display = "none";
            }
        });

        const countText = document.getElementById("studentCountText");
        if (countText) {
            countText.textContent = `${visibleCount} students displayed`;
        }
    }

    if (searchInput) searchInput.addEventListener("input", filterTable);
    if (statusFilter) statusFilter.addEventListener("change", filterTable);

    const rejectionSelect = document.getElementById("rejectionPresetSelect");
    if (rejectionSelect) {
        rejectionSelect.addEventListener("change", toggleCustomReasonInput);
    }

    // Global Click Delegation for Review Buttons
    document.addEventListener("click", function (e) {
        const reviewBtn = e.target.closest(".view-btn, .review-btn, [data-matrix]");
        if (reviewBtn) {
            const matrix = reviewBtn.getAttribute("data-matrix") || reviewBtn.dataset.matrix;
            if (matrix) {
                e.preventDefault();
                openStudent(matrix);
            }
        }
    });

    const studentModal = document.getElementById("studentModal");
    if (studentModal) {
        studentModal.addEventListener("click", function (event) {
            if (event.target === studentModal) closeAllModals();
        });
    }

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") closeAllModals();
    });
});

function openRejectionModal(callback, customOptions = null) {
    rejectionCallback = callback;
    const select = document.getElementById("rejectionPresetSelect");
    const customText = document.getElementById("customReasonText");

    if (select) {
        if (customOptions && Array.isArray(customOptions)) {
            select.innerHTML = customOptions.map(opt => `<option value="${escapeHtml(opt)}">${escapeHtml(opt)}</option>`).join('');
        } else {
            // Default options for forms & extra-curricular
            select.innerHTML = `
                <option value="Wrong input / activity details entered">Wrong input / activity details entered</option>    
                <option value="No certificate / proof document attached">No certificate / proof document attached</option>
                <option value="Invalid or unreadable certificate">Invalid or unreadable certificate</option>
                <option value="Duplicate submission">Duplicate submission</option>
                <option value="Other">Other (Specify below)</option>
            `;
        }
        select.selectedIndex = 0;
    }

    if (customText) customText.value = "";
    toggleCustomReasonInput();

    const modal = document.getElementById("rejectionReasonModal");
    if (modal) {
        modal.style.setProperty("display", "flex", "important");
        modal.style.setProperty("pointer-events", "auto", "important");
        modal.classList.add("show");
    }
}

function toggleCustomReasonInput() {
    const select = document.getElementById("rejectionPresetSelect");
    const customWrapper = document.getElementById("customReasonWrapper");
    if (select && customWrapper) {
        customWrapper.style.display = select.value === "Other" ? "block" : "none";
    }
}

function closeRejectionModal() {
    const modal = document.getElementById("rejectionReasonModal");
    if (modal) {
        modal.style.setProperty("display", "none", "important");
        modal.style.setProperty("pointer-events", "none", "important");
        modal.classList.remove("show");
    }
    rejectionCallback = null;
}

function confirmRejectionSubmit() {
    const select = document.getElementById("rejectionPresetSelect");
    const customText = document.getElementById("customReasonText");
    
    let finalReason = select ? select.value : "";
    if (finalReason === "Other") {
        finalReason = customText ? customText.value.trim() : "";
        if (!finalReason) {
            alert("Please fill in the custom rejection details.");
            return;
        }
    }

    if (rejectionCallback) {
        rejectionCallback(finalReason);
    }
    closeRejectionModal();
}

function openStudent(matrixNumber) {
    const modal = document.getElementById("studentModal");
    const content = document.getElementById("studentModalContent");

    if (!modal || !content) return;

    modal.style.setProperty("display", "flex", "important");
    modal.style.setProperty("pointer-events", "auto", "important");
    modal.classList.add("show");

    content.innerHTML = `
        <div class="modal-section" style="padding: 20px; text-align: center;">
            <h3>Loading Student Verification Details</h3>
            <p>Please wait...</p>
        </div>
    `;

    loadStudentDetails(matrixNumber);
}

async function loadStudentDetails(matrixNumber) {
    const content = document.getElementById("studentModalContent");
    if (!content) return;

    try {
        const params = new URLSearchParams(window.location.search);
        const year = params.get("year");

        let url = `${DETAILS_URL}?matrix_number=${encodeURIComponent(matrixNumber)}`;
        if (year) url += "&year=" + encodeURIComponent(year);

        const response = await fetch(url, {
            method: "GET",
            headers: { "Accept": "application/json" }
        });

        const rawText = await response.text();
        let data;

        try {
            data = JSON.parse(rawText);
        } catch (jsonError) {
            console.error("Raw Response Causing JSON Error:", rawText);
            content.innerHTML = `<div class="modal-section" style="padding:20px;"><h3>Server Response Error</h3><p>The server returned an invalid response.</p></div>`;
            return;
        }

        if (!data.success) {
            content.innerHTML = `<div class="modal-section" style="padding:20px;"><h3>Unable to Load Student</h3><p>${escapeHtml(data.message || "Details could not be loaded.")}</p></div>`;
            return;
        }

        content.dataset.matrixNumber = matrixNumber;
        displayStudentDetails(data);

    } catch (error) {
        content.innerHTML = `<div class="modal-section" style="padding:20px;"><h3>Error Loading Student</h3><p>${escapeHtml(error.message)}</p></div>`;
    }
}

function displayStudentDetails(data) {
    const content = document.getElementById("studentModalContent");
    if (!content) return;

    const student = data.student || {};
    const cocurricular = Array.isArray(data.cocurricular) ? data.cocurricular : [];
    const extra = Array.isArray(data.extra) ? data.extra : [];
    const certificates = Array.isArray(data.certificates) ? data.certificates : [];

    currentMatrixNumber = student.matrix_number;

    content.innerHTML = `
        <div class="pajsk-detail-modal">
            <div class="modal-header">
                <div>
                    <h2>${escapeHtml(student.student_name)}</h2>
                    <p>Matrix: <strong>${escapeHtml(student.matrix_number)}</strong> | Class: <strong>${escapeHtml(student.class_name)} (${escapeHtml(student.form_level)})</strong></p>
                </div>
                <button type="button" class="close-modal" onclick="closeAllModals()">×</button>
            </div>

            <!-- SECTION 1: REGISTRATION & POSITION -->
            <div class="modal-section">
                <div class="section-title">
                    <h3>1. Activity & Position Registration</h3>
                </div>
                ${renderRegistrationSection(cocurricular)}
            </div>

            <!-- SECTION 2: ATTENDANCE RECORDS -->
            <div class="modal-section">
                <div class="section-title">
                    <h3>2. Attendance Records</h3>
                </div>
                ${renderAttendanceSection(cocurricular)}
            </div>

            <!-- SECTION 3: FORM SUBMISSIONS & CERTIFICATES -->
            <div class="modal-section">
                <div class="section-title">
                    <h3>3. Activity Form Submissions & Certificates</h3>
                </div>
                ${renderFormSubmissionsSection(cocurricular, certificates)}
            </div>

            <!-- SECTION 4: EXTRA-CURRICULAR SUBMISSIONS -->
            <div class="modal-section">
                <div class="section-title">
                    <h3>4. Extra-Curricular Submissions</h3>
                </div>
                ${renderExtraSection(extra, certificates)}
            </div>
        </div>
    `;
}

function renderRegistrationSection(cocurricular) {
    if (!cocurricular.length) {
        return '<p class="text-muted">No co-curricular activities registered.</p>';
    }

    return cocurricular.map(item => {

        const status = String(
            item.verification_status || 'Pending'
        );

        return `
            <div class="detail-category" style="margin-bottom: 12px; padding: 12px; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px;">
                <div style="display:flex; justify-content:space-between; align-items:center;">
                    <div>
                        <strong style="font-size: 15px; color:#2d3748;">
                            ${escapeHtml(item.category)}:
                            ${escapeHtml(item.activity_name)}
                        </strong>

                        <div style="font-size: 13px; color: #4a5568; margin-top: 4px;">
                            Position:
                            <strong>
                                ${escapeHtml(item.position_title || 'Ahli Biasa / Member')}
                            </strong>
                            (Score:
                            <strong>
                                ${escapeHtml(item.position_score || '0.00')}
                            </strong>)
                        </div>
                    </div>

                    <div>
                        ${
                            status === 'Approved'
                            ? `
                                <span class="status-pill status-approved">
                                    Approved
                                </span>
                              `
                            : `
                                <div style="display:flex; gap:8px;">
                                    <button class="reject-button" onclick="promptRegistrationRejection(${item.cocurriculum_id})">
                                        Reject
                                    </button>
                                    <button class="approve-button" onclick="verifyRecord(${item.cocurriculum_id}, 'Approved', 'update_registration')">
                                        <i class="fa-solid fa-check"></i>
                                        Approve
                                    </button>
                                </div>
                              `
                        }
                    </div>
                </div>
            </div>
        `;

    }).join('');
}

function renderAttendanceSection(cocurricular) {
    if (!cocurricular.length) return '<p class="text-muted">No attendance activity found.</p>';

    return cocurricular.map(cocu => {
        const list = cocu.attendance || [];
        const approvedCount = list.filter(att => att.verification_status === 'Approved').length;

        return `
            <div class="detail-category" style="margin-bottom: 14px; padding: 12px; background: #f8fafc; border-radius: 6px;">
                <div style="display:flex; justify-content:space-between; margin-bottom: 8px;">
                    <strong>${escapeHtml(cocu.category)} - ${escapeHtml(cocu.activity_name)}</strong>
                    <span style="font-size:12px; color:#4a5568;">Approved Attendance: <strong>${approvedCount} / 12</strong></span>
                </div>
                <div class="detail-list">
                    ${list.length ? list.map(att => `
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; padding: 8px 0; border-bottom: 1px solid #edf2f7;">
                            <div>
                                <div>
                                    <strong>${escapeHtml(att.activity_name)}</strong> 
                                    <span style="color:#718096; font-size:12px;">(${escapeHtml(att.activity_date)})</span>
                                    <span class="status-pill status-${(att.verification_status || 'pending').toLowerCase()}" style="margin-left: 8px; font-size:10px;">
                                        ${escapeHtml(att.verification_status || 'Pending')}
                                    </span>
                                </div>
                                <div style="font-size:12px; color:#4a5568; margin-top:4px;">
                                    <strong>Attendance Status:</strong> ${escapeHtml(att.attendance_status || 'Present')}
                                </div>
                                ${att.file_path ? `
                                    <div style="font-size:12px; margin-top:4px;">
                                        <strong>Attached File:</strong> 
                                        <a href="${escapeHtml(att.file_path)}" target="_blank" rel="noopener noreferrer" style="color:#2b6cb0; text-decoration:underline;">
                                            📄 View File
                                        </a>
                                    </div>
                                ` : ''}
                                ${att.verification_note ? `<div style="font-size:11px; color:#c53030; margin-top:2px;"><strong>Rejection Reason:</strong> ${escapeHtml(att.verification_note)}</div>` : ''}
                            </div>
                            <div style="display:flex; gap:6px; margin-left:10px;">
                                ${att.verification_status === 'Pending' ? `
                                    <button class="reject-button" onclick="promptAttendanceRejection(${att.attendance_id})">Reject</button>
                                    <button class="approve-button" onclick="verifyAttendance(${att.attendance_id}, 'Approved')">Approve</button>
                                ` : ''}
                            </div>
                        </div>
                    `).join('') : '<div class="text-muted" style="font-size:12px;">No attendance sessions submitted yet.</div>'}
                </div>
            </div>
        `;
    }).join('');
}

function renderFormSubmissionsSection(cocurricular, certificates) {
    if (!cocurricular.length) {
        return '<p class="text-muted">No form details found.</p>';
    }

    return cocurricular.map(item => {
        const attachedCerts = certificates.filter(
            c => Number(c.cocu_id) === Number(item.cocurriculum_id)
        );

        // 1. Check if any actual form content was submitted
        const hasParticipation = item.participation && item.participation.length > 0;
        const hasAchievement = item.achievement && item.achievement.length > 0;
        const hasService = item.service && item.service.length > 0;
        const hasCommitment = item.commitment && item.commitment.length > 0;

        const hasFormSubmitted = hasParticipation || hasAchievement || hasService || hasCommitment || attachedCerts.length > 0;

        // 2. If no forms are submitted, show the empty state and skip the buttons
        if (!hasFormSubmitted) {
            return `
                <div class="detail-category" style="margin-bottom: 15px; padding:12px; border:1px solid #cbd5e0; border-radius:6px; background:#fff;">
                    <h4 style="margin:0 0 8px 0; color:#2b6cb0;">
                        ${escapeHtml(item.category)}: ${escapeHtml(item.activity_name)}
                    </h4>
                    <span class="text-muted" style="font-size:13px; font-style:italic;">No forms submitted.</span>
                </div>
            `;
        }

        // 3. Render standard form details if data exists
        const status = String(item.verification_status || 'Pending');
        
        // Show approval buttons if the activity is pending OR if a newly attached certificate is pending
        const hasPendingCerts = attachedCerts.some(c => c.verification_status === 'Pending');
        const showButtons = status === 'Pending' || hasPendingCerts;

        return `
            <div class="detail-category" style="margin-bottom: 15px; padding:12px; border:1px solid #cbd5e0; border-radius:6px; background:#fff;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                    <h4 style="margin:0; color:#2b6cb0;">
                        ${escapeHtml(item.category)}: ${escapeHtml(item.activity_name)}
                    </h4>
                    <span class="status-pill status-${status.toLowerCase()}">
                        ${escapeHtml(status)}
                    </span>
                </div>

                <div style="font-size:12px; background:#f7fafc; padding:8px; border-radius:4px; margin-bottom:8px;">
                    <div>
                        <strong>Participation:</strong>
                        ${hasParticipation ? item.participation.map(p => `${escapeHtml(p.participation_level)} (${escapeHtml(p.participation_score)} pts)`).join(', ') : 'None'}
                    </div>
                    <div>
                        <strong>Achievement:</strong>
                        ${hasAchievement ? item.achievement.map(a => `${escapeHtml(a.participation_level)} - ${escapeHtml(a.participation_rank)} (${escapeHtml(a.participation_score)} pts)`).join(', ') : 'None'}
                    </div>
                </div>

                <div style="font-size:12px; border-top:1px dashed #e2e8f0; padding-top:8px; margin-top:8px;">
                    <strong>Attached Certificates:</strong>
                    ${attachedCerts.length ? attachedCerts.map(cert => {
                        const certStatus = String(cert.verification_status || 'Pending');
                        return `
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:4px; background:#edf2f7; padding:6px 10px; border-radius:4px;">
                                <span>📄 <strong>${escapeHtml(cert.cert_name)}</strong></span>
                                <span class="status-pill status-${certStatus.toLowerCase()}" style="font-size:10px;">${escapeHtml(certStatus)}</span>
                            </div>
                        `;
                    }).join('') : '<span class="text-muted"> No proof documents attached.</span>'}
                </div>

                ${item.verification_note ? `<div style="color:#c53030; font-size:11px; margin-top:6px;">Reason: ${escapeHtml(item.verification_note)}</div>` : ''}

                ${showButtons ? `
                    <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:12px; border-top:1px solid #edf2f7; padding-top:8px;">
                        <button class="reject-button" onclick="promptFormRejection(${item.cocurriculum_id}, 'update_cocurricular_form')">Reject Form</button>
                        <button class="approve-button" onclick="verifyFormWithCerts(${item.cocurriculum_id}, 'Approved', 'update_cocurricular_form')">Approve Form</button>
                    </div>
                ` : ''}
            </div>
        `;
    }).join('');
}

function renderExtraSection(extra, certificates) {
    if (!extra.length) return '<p class="text-muted">No extra-curricular records found.</p>';

    return extra.map(item => {
        const attachedCerts = certificates.filter(c => Number(c.extra_score_id) === Number(item.extra_score_id));
        const status = item.verification_status || 'Pending';

        return `
            <div class="detail-category" style="margin-bottom: 12px; padding:12px; border:1px solid #cbd5e0; border-radius:6px; background:#fff;">
                <div style="display:flex; justify-content:space-between; align-items:center;">
                    <div>
                        <strong>${escapeHtml(item.element_type)}</strong>
                        <div style="font-size:12px; color:#4a5568; margin-top:2px;">Description: ${escapeHtml(item.description || '-')} | Score: ${escapeHtml(item.extra_score || '0.00')}</div>
                    </div>
                    <span class="status-pill status-${status.toLowerCase()}">${escapeHtml(status)}</span>
                </div>
                
                <div style="margin-top:8px; font-size:12px;">
                    <strong>Attached Certificates:</strong>
                    ${attachedCerts.length ? attachedCerts.map(c => {
                        const certStatus = String(c.verification_status || 'Pending');
                        return `
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:4px; background:#edf2f7; padding:4px 8px; border-radius:4px;">
                                <span>📄 ${escapeHtml(c.cert_name)}</span>
                                <span class="status-pill status-${certStatus.toLowerCase()}" style="font-size:10px;">${escapeHtml(certStatus)}</span>
                            </div>
                        `;
                    }).join('') : '<span class="text-muted"> No proof documents attached.</span>'}
                </div>

                ${item.verification_note ? `<div style="color:#c53030; font-size:11px; margin-top:6px;">Reason: ${escapeHtml(item.verification_note)}</div>` : ''}

                ${status === 'Pending' ? `
                    <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:12px; border-top:1px solid #edf2f7; padding-top:8px;">
                        <button class="reject-button" onclick="promptExtraRejection(${item.extra_score_id})">Reject</button>
                        <button class="approve-button" onclick="verifyExtra(${item.extra_score_id}, 'Approved')">Approve</button>
                    </div>
                ` : ''}
            </div>
        `;
    }).join('');
}                

function promptAttendanceRejection(attendanceId) {
    const attendanceReasons = [
        "Student was absent on this date",
        "Wrong session / meeting date selected",
        "Activity / meeting was canceled",
        "Duplicate attendance submission",
        "Submitted under incorrect club / sport / uniform body",
        "Other"
    ];

    openRejectionModal((reason) => {
        verifyAttendance(attendanceId, 'Rejected', reason);
    }, attendanceReasons);
}

function promptRegistrationRejection(cocurriculum_id) {
    openRejectionModal((reason) => {
        verifyRecord(cocurriculum_id, 'Rejected', 'update_registration', reason);
    });
}

function verifyAttendance(attendanceId, status, verificationNote = '') {
    const formData = new FormData();
    formData.append('action', 'update_attendance');
    formData.append('attendance_id', attendanceId);
    formData.append('status', status);
    formData.append('verification_note', verificationNote);

    fetch(ACTION_URL, { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (!data.success) throw new Error(data.message || 'Unable to update attendance.');
            alert(data.message || "Attendance status updated.");
            if (currentMatrixNumber) loadStudentDetails(currentMatrixNumber);
        })
        .catch(err => alert(err.message));
}

function promptFormRejection(id, actionType) {
    openRejectionModal((reason) => {
        verifyFormWithCerts(id, 'Rejected', actionType, reason);
    });
}

function verifyFormWithCerts(id, status, actionType, note = '') {

    const formData = new FormData();

    formData.append(
        'action',
        actionType
    );

    formData.append(
        'cocurriculum_id',
        id
    );

    formData.append(
        'status',
        status
    );

    formData.append(
        'verification_note',
        note
    );

    fetch(ACTION_URL, {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {

        if (!data.success) {
            throw new Error(
                data.message ||
                'Unable to update form submission.'
            );
        }

        alert(
            data.message ||
            'Activity form status updated.'
        );

        if (currentMatrixNumber) {
            loadStudentDetails(
                currentMatrixNumber
            );
        }

    })
    .catch(err => {
        alert(err.message);
    });
}

function promptExtraRejection(extraId) {
    openRejectionModal((reason) => {
        verifyExtra(extraId, 'Rejected', reason);
    });
}

function verifyExtra(extraId, status, note = '') {
    const formData = new FormData();
    formData.append('action', 'update_extra');
    formData.append('extra_score_id', extraId);
    formData.append('status', status);
    formData.append('verification_note', note);

    fetch(ACTION_URL, { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if (!data.success) throw new Error(data.message || 'Unable to update extra-curricular record.');
            alert(data.message || "Extra-curricular status updated.");
            if (currentMatrixNumber) loadStudentDetails(currentMatrixNumber);
        })
        .catch(err => alert(err.message));
}

async function verifyRecord(id, status, actionType, note = '') {
    if (!id) {
        return alert("Invalid record ID.");
    }

    // Only prompt confirmation if the teacher is approving
    if (status === 'Approved' && !confirm("Are you sure you want to approve this activity registration?")) {
        return;
    }

    try {
        const formData = new URLSearchParams();
        formData.append("action", actionType);
        formData.append("cocurriculum_id", id);
        formData.append("status", status);
        formData.append("verification_note", note); // Ensure the note is sent to the DB

        const response = await fetch(ACTION_URL, {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded",
                "Accept": "application/json"
            },
            body: formData.toString()
        });

        const data = await response.json();

        if (!data.success) {
            throw new Error(data.message || "Action failed.");
        }

        alert(data.message || `Activity registration ${status.toLowerCase()}!`);

        if (currentMatrixNumber) {
            await loadStudentDetails(currentMatrixNumber);
        }

    } catch (error) {
        alert(error.message);
    }
}

function closeAllModals() {
    document.querySelectorAll(".modal-overlay").forEach(m => {
        m.style.setProperty("display", "none", "important");
        m.style.setProperty("pointer-events", "none", "important");
        m.classList.remove("show");
    });
    closeRejectionModal();
}

function escapeHtml(value) {
    if (value === null || value === undefined) return "";
    return String(value)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}