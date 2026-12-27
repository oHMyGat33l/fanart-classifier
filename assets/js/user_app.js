(() => {
  let historyAlertTimer = null;
  let isDelegationBound = false;

  function escapeHtml(value) {
    return String(value ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function buildEndpointUrl(endpoint, extraParams = null) {
    const raw = String(endpoint || "../api/classification_detail.php").trim();
    const urlObj = new URL(raw, window.location.href);
    if (extraParams && typeof extraParams === "object") {
      Object.entries(extraParams).forEach(([k, v]) => {
        if (v !== undefined && v !== null) {
          urlObj.searchParams.set(k, String(v));
        }
      });
    }
    return urlObj.toString();
  }

  function setClassTokens(el, tokens, active) {
    if (!el || !el.classList) return;
    const list = String(tokens || "")
      .trim()
      .split(/\s+/)
      .filter(Boolean);
    list.forEach((cls) => {
      el.classList.toggle(cls, Boolean(active));
    });
  }

  function renderFeedbackBadgeHtml(feedback) {
    if (feedback === "Correct") {
      return `<span class="badge rounded-pill bg-success bg-opacity-10 text-success border border-success-subtle px-2.5 py-1">Sesuai</span>`;
    }
    if (feedback === "Incorrect") {
      return `<span class="badge rounded-pill bg-danger bg-opacity-10 text-danger border border-danger-subtle px-2.5 py-1">Tidak Sesuai</span>`;
    }
    return `<span class="badge rounded-pill bg-secondary bg-opacity-10 text-secondary border px-2.5 py-1">Belum ada</span>`;
  }

  function getFeedbackLabelText(feedback) {
    if (feedback === "Correct") return "Sesuai";
    if (feedback === "Incorrect") return "Tidak Sesuai";
    return "Belum ada";
  }

  function applyFeedbackColorClass(el, feedback) {
    if (!el) return;
    el.classList.remove("text-success", "text-danger", "text-secondary", "fw-semibold");
    if (feedback === "Correct") {
      el.classList.add("text-success", "fw-semibold");
    } else if (feedback === "Incorrect") {
      el.classList.add("text-danger", "fw-semibold");
    } else {
      el.classList.add("text-secondary");
    }
  }

  function updateFeedbackTextInScope(scopeEl, feedback) {
    if (!scopeEl) return;
    const targetText = getFeedbackLabelText(feedback);
    const statusRegex = /(?:Tidak\s+Sesuai|Sesuai|Belum\s+ada)/i;

    const walker = document.createTreeWalker(scopeEl, NodeFilter.SHOW_TEXT);
    const textNodes = [];
    let currentNode;
    while ((currentNode = walker.nextNode())) {
      if (statusRegex.test(currentNode.nodeValue || "")) {
        textNodes.push(currentNode);
      }
    }

    textNodes.forEach((node) => {
      const parentEl = node.parentElement;
      if (!parentEl) return;
      if (parentEl.closest("button, .btn, #classificationDetailModal, thead")) return;

      node.nodeValue = node.nodeValue.replace(/(?:Tidak\s+Sesuai|Sesuai|Belum\s+ada)/gi, targetText);

      if (/^(?:Tidak\s+Sesuai|Sesuai|Belum\s+ada)$/i.test((parentEl.textContent || "").trim())) {
        parentEl.classList.remove("d-none");
        applyFeedbackColorClass(parentEl, feedback);
      }
    });
  }

  function findTableRowsForId(id) {
    const numId = Number(id);
    if (!numId) return [];

    const rows = new Set();

    document.querySelectorAll(`tr[data-id="${numId}"], tr[data-classification-id="${numId}"]`).forEach((tr) => rows.add(tr));

    document.querySelectorAll(`.btn-ajax-detail[data-id="${numId}"], .btn-history-delete[data-id="${numId}"]`).forEach((btn) => {
      const tr = btn.closest("tr");
      if (tr) rows.add(tr);
    });

    return Array.from(rows);
  }

  function findSpecificCardsForId(id) {
    const numId = Number(id);
    if (!numId) return [];

    const cards = new Set();

    document.querySelectorAll(`[data-id="${numId}"], [data-classification-id="${numId}"], [data-record-id="${numId}"]`).forEach((el) => {
      if (el.closest("tr")) return;
      const cardContainer = el.closest(".mobile-hist-card, .admin-hist-card, .classification-card, .history-card, .mobile-card, .card");
      if (cardContainer && !cardContainer.closest("tr")) {
        cards.add(cardContainer);
      } else if (el.matches(".mobile-hist-card, .admin-hist-card, .classification-card, .history-card, .mobile-card")) {
        cards.add(el);
      }
    });

    document.querySelectorAll(`[data-id="${numId}"], [data-classification-id="${numId}"]`).forEach((childEl) => {
      if (childEl.closest("tr") || childEl.closest("#classificationDetailModal")) return;
      const parentCard = childEl.parentElement ? childEl.parentElement.closest(".mobile-hist-card, .admin-hist-card, .classification-card, .history-card, .mobile-card, [class*='card']") : null;
      if (parentCard && !parentCard.closest("tr") && !parentCard.closest("#classificationDetailModal")) {
        cards.add(parentCard);
      }
    });

    return Array.from(cards);
  }

  function syncTableFeedbackBadge(id, feedback) {
    const numId = Number(id);
    if (!numId) return;

    const rows = findTableRowsForId(numId);
    rows.forEach((row) => {
      const badgeCell = row.querySelector(".feedback-cell, .col-feedback");
      if (badgeCell) {
        badgeCell.innerHTML = renderFeedbackBadgeHtml(feedback);
      } else {
        updateFeedbackTextInScope(row, feedback);
      }
    });

    const specificCards = findSpecificCardsForId(numId);
    specificCards.forEach((cardEl) => {
      const fbSpan = cardEl.querySelector(".mobile-hist-feedback, .admin-hist-feedback, .feedback-text, .card-feedback");
      if (fbSpan) {
        fbSpan.classList.remove("d-none", "text-success", "text-danger", "text-secondary", "fw-semibold");
        if (feedback === "Correct") {
          fbSpan.textContent = "Sesuai";
          fbSpan.classList.add("text-success", "fw-semibold");
        } else if (feedback === "Incorrect") {
          fbSpan.textContent = "Tidak Sesuai";
          fbSpan.classList.add("text-danger", "fw-semibold");
        } else {
          fbSpan.textContent = "Belum ada";
          fbSpan.classList.add("text-secondary");
        }
      }

      const badgeHolder = cardEl.querySelector(".feedback-cell, .col-feedback, .feedback-badge");
      if (badgeHolder) {
        badgeHolder.innerHTML = renderFeedbackBadgeHtml(feedback);
      }

      updateFeedbackTextInScope(cardEl, feedback);
    });
  }

  function hideHistoryAlert() {
    if (historyAlertTimer) {
      clearTimeout(historyAlertTimer);
      historyAlertTimer = null;
    }
    const alertEl = document.getElementById("historyActionAlert");
    if (alertEl) {
      alertEl.classList.add("d-none");
    }
  }

  function showHistoryAlert(message, type = "success", durationMs = 2200) {
    let alertEl = document.getElementById("historyActionAlert");
    if (!alertEl) {
      const mainEl = document.querySelector(".user-main");
      const panelEl = mainEl ? mainEl.querySelector(".wire-panel") : null;
      if (mainEl && panelEl) {
        alertEl = document.createElement("div");
        alertEl.id = "historyActionAlert";
        alertEl.setAttribute("role", "alert");
        mainEl.insertBefore(alertEl, panelEl);
      }
    }
    if (!alertEl) return;

    if (historyAlertTimer) {
      clearTimeout(historyAlertTimer);
      historyAlertTimer = null;
    }

    alertEl.className = `alert alert-${type} rounded-3 py-2 px-3 small mb-4`;
    alertEl.textContent = message;
    alertEl.classList.remove("d-none");
    alertEl.scrollIntoView({ behavior: "smooth", block: "nearest" });

    if (durationMs > 0) {
      historyAlertTimer = setTimeout(() => {
        alertEl.classList.add("d-none");
        historyAlertTimer = null;
      }, durationMs);
    }
  }

  function getBootstrapModalClass() {
    if (window.bootstrap && typeof window.bootstrap.Modal === "function") {
      return window.bootstrap.Modal;
    }
    if (typeof bootstrap !== "undefined" && bootstrap && typeof bootstrap.Modal === "function") {
      return bootstrap.Modal;
    }
    return null;
  }

  function forceHideDetailModal() {
    const modalEl = document.getElementById("classificationDetailModal");
    if (modalEl) {
      const bsClass = getBootstrapModalClass();
      if (bsClass) {
        try {
          const inst = bsClass.getInstance(modalEl);
          if (inst) inst.hide();
        } catch (_) {}
      }

      modalEl.classList.remove("show");
      modalEl.setAttribute("aria-hidden", "true");
      modalEl.removeAttribute("aria-modal");
      modalEl.style.removeProperty("display");
      modalEl.style.removeProperty("opacity");
      modalEl.style.removeProperty("z-index");
    }

    document.body.classList.remove("modal-open");
    document.body.style.removeProperty("overflow");
    document.body.style.removeProperty("padding-right");

    document.querySelectorAll("#manualDetailBackdrop, .modal-backdrop").forEach((backdrop) => {
      backdrop.remove();
    });
  }

  function forceShowDetailModal() {
    const modalEl = document.getElementById("classificationDetailModal");
    if (!modalEl) return;

    document.querySelectorAll("#manualDetailBackdrop, .modal-backdrop").forEach((el) => el.remove());

    const backdrop = document.createElement("div");
    backdrop.id = "manualDetailBackdrop";
    backdrop.className = "modal-backdrop fade show";
    backdrop.style.setProperty("z-index", "1990", "important");
    backdrop.style.setProperty("background-color", "rgba(15, 23, 42, 0.45)", "important");
    backdrop.addEventListener("click", (ev) => {
      ev.preventDefault();
      ev.stopPropagation();
      forceHideDetailModal();
    });
    document.body.appendChild(backdrop);

    modalEl.classList.add("show");
    modalEl.removeAttribute("aria-hidden");
    modalEl.setAttribute("aria-modal", "true");
    modalEl.style.setProperty("display", "block", "important");
    modalEl.style.setProperty("opacity", "1", "important");
    modalEl.style.setProperty("z-index", "2000", "important");
    document.body.classList.add("modal-open");

    const bsClass = getBootstrapModalClass();
    if (bsClass) {
      try {
        bsClass.getOrCreateInstance(modalEl, { backdrop: false, keyboard: true });
      } catch (_) {}
    }
  }

  function renderLoadingState() {
    const modalBody = document.getElementById("ajaxDetailBody");
    const modalMeta = document.getElementById("ajaxDetailMeta");
    if (modalMeta) {
      modalMeta.textContent = "Memuat data klasifikasi...";
    }
    if (modalBody) {
      modalBody.innerHTML = `
        <div class="text-center py-5">
          <div class="spinner-border text-primary" role="status"></div>
          <div class="small text-secondary mt-2">Mengambil detail klasifikasi...</div>
        </div>
      `;
    }
  }

  function renderErrorState(message) {
    const modalBody = document.getElementById("ajaxDetailBody");
    const modalMeta = document.getElementById("ajaxDetailMeta");
    if (modalMeta) {
      modalMeta.textContent = "Gagal memuat data";
    }
    if (modalBody) {
      modalBody.innerHTML = `
        <div class="alert alert-danger rounded-3 mb-0 small">
          ${escapeHtml(message || "Terjadi kesalahan saat memuat detail.")}
        </div>
      `;
    }
  }

  function renderFeedbackSection(data) {
    const feedback = String(data.user_feedback || "");
    const canFeedback = Boolean(data.can_feedback);

    if (!canFeedback) {
      let badgeHtml = `<span class="badge rounded-pill bg-secondary bg-opacity-10 text-secondary border px-2.5 py-1">Belum ada</span>`;
      if (feedback === "Correct") {
        badgeHtml = `<span class="badge rounded-pill bg-success bg-opacity-10 text-success border border-success-subtle px-2.5 py-1">Sesuai (Correct)</span>`;
      } else if (feedback === "Incorrect") {
        badgeHtml = `<span class="badge rounded-pill bg-danger bg-opacity-10 text-danger border border-danger-subtle px-2.5 py-1">Tidak Sesuai (Incorrect)</span>`;
      }

      return `
        <div class="pt-3 border-top d-flex flex-wrap align-items-center justify-content-between gap-2">
          <div>
            <div class="small fw-semibold text-dark">Umpan Balik Pengguna</div>
            <div id="feedbackStatus" class="text-secondary" style="font-size: 0.75rem;">
              Mode pemantauan: umpan balik hanya dapat diubah oleh pemilik data.
            </div>
          </div>
          <div>${badgeHtml}</div>
        </div>
      `;
    }

    const correctClass = feedback === "Correct" ? "btn-success" : "btn-outline-success bg-white";
    const incorrectClass = feedback === "Incorrect" ? "btn-danger" : "btn-outline-danger bg-white";
    const feedbackStatusText = feedback !== "" ? `Status tersimpan: ${escapeHtml(feedback)}` : "Belum ada umpan balik tersimpan";

    return `
      <div class="pt-3 border-top">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
          <div>
            <div class="small fw-semibold text-dark">Umpan Balik Prediksi</div>
            <div id="feedbackStatus" class="text-secondary" style="font-size: 0.75rem;">${feedbackStatusText}</div>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <button type="button"
              class="btn btn-sm rounded-3 px-3 fw-medium btn-feedback-action ${correctClass}"
              data-id="${Number(data.id)}" data-feedback="Correct">
              Sesuai (Correct)
            </button>
            <button type="button"
              class="btn btn-sm rounded-3 px-3 fw-medium btn-feedback-action ${incorrectClass}"
              data-id="${Number(data.id)}" data-feedback="Incorrect">
              Tidak Sesuai (Incorrect)
            </button>
          </div>
        </div>
      </div>
    `;
  }

  function renderDetailContent(data) {
    const modalBody = document.getElementById("ajaxDetailBody");
    const modalMeta = document.getElementById("ajaxDetailMeta");
    const modalTitle = document.getElementById("classificationDetailModalLabel");
    if (!modalBody) return;

    const details = Array.isArray(data.details) ? data.details : [];
    const xai = data.xai || {};
    const imgUrl = escapeHtml(data.image_url || "");
    const resnetUrl = escapeHtml(xai.resnet50 || data.image_url || "");
    const effnetUrl = escapeHtml(xai.efficientnet_b3 || data.image_url || "");
    const vitUrl = escapeHtml(xai.vit_b16 || data.image_url || "");

    if (modalTitle) {
      modalTitle.textContent = "Detail Hasil Klasifikasi";
    }

    if (modalMeta) {
      modalMeta.textContent = `ID #${escapeHtml(data.id)} • Pengguna: ${escapeHtml(data.full_name)} (@${escapeHtml(data.username)}) • ${escapeHtml(data.created_at)}`;
    }

    const isHumanMain = String(data.predicted_label || "").toLowerCase() === "human";
    const resultBannerClass = isHumanMain ? "bg-success bg-opacity-10 border-success-subtle" : "bg-primary bg-opacity-10 border-primary-subtle";
    const scoreAccentClass = isHumanMain ? "text-success" : "text-primary";

    let modelRowsHtml = `<div class="small text-secondary">Belum ada rincian per model tersimpan untuk data ini.</div>`;
    if (details.length > 0) {
      modelRowsHtml =
        `<div class="d-flex flex-column gap-2">` +
        details
          .map((d) => {
            const isModelHuman = String(d.predicted_label || "").toLowerCase() === "human";
            const badgeTone = isModelHuman ? "bg-success text-success border-success-subtle" : "bg-primary text-primary border-primary-subtle";

            return `
              <div class="d-flex align-items-center justify-content-between gap-2 px-3 py-2 rounded-3 bg-light">
                <div class="min-w-0">
                  <div class="fw-semibold text-dark small text-nowrap">${escapeHtml(d.model_name)}</div>
                  <div class="text-secondary" style="font-size: 0.72rem;">${escapeHtml(d.label_text)}</div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                  <span class="fw-bold text-dark small">${escapeHtml(d.confidence_pct)}</span>
                  <span class="badge rounded-pill ${badgeTone} bg-opacity-10 border px-2 py-0.5" style="font-size: 0.68rem;">
                    ${isModelHuman ? "HUMAN" : "AI"}
                  </span>
                </div>
              </div>
            `;
          })
          .join("") +
        `</div>`;
    }

    const xaiBadge = data.has_custom_xai
      ? `<span class="badge rounded-pill bg-success bg-opacity-10 text-success border border-success-subtle px-2.5 py-1" style="font-size: 0.72rem;">Grad-CAM &amp; Rollout</span>`
      : `<span class="badge rounded-pill bg-secondary bg-opacity-10 text-secondary border px-2.5 py-1" style="font-size: 0.72rem;">Menampilkan citra masukan (file XAI belum tersimpan)</span>`;

    modalBody.innerHTML = `
      <div class="row g-4 mb-4">
        <div class="col-lg-5">
          <div class="bg-white rounded-4 border p-3 p-sm-4 h-100 d-flex flex-column">
            <h6 class="fw-bold text-dark mb-3">Gambar Masukan</h6>
            <div class="text-center bg-light rounded-3 p-3 flex-grow-1 d-flex flex-column align-items-center justify-content-center">
              ${
                imgUrl
                  ? `<img src="${imgUrl}" alt="Preview Gambar Ilustrasi Fanart 2D" class="img-fluid rounded-3" style="max-height: 260px; object-fit: contain;" onerror="this.style.display='none'">`
                  : `<div class="small text-secondary py-4">Gambar tidak tersedia</div>`
              }
              <div class="text-secondary mt-2.5" style="font-size: 0.76rem;">Preview Gambar Ilustrasi Fanart 2D</div>
            </div>
          </div>
        </div>

        <div class="col-lg-7">
          <div class="bg-white rounded-4 border p-3 p-sm-4 h-100 d-flex flex-column justify-content-between gap-3">
            <div>
              <h6 class="fw-bold text-dark mb-3">Hasil Akhir (Voting Model)</h6>

              <div class="p-3 rounded-3 border ${resultBannerClass} mb-3">
                <div class="fw-bold fs-5 text-dark lh-sm">
                  ${escapeHtml(data.label_text)} (${escapeHtml(data.badge_text)})
                </div>
                <div class="small fw-semibold ${scoreAccentClass} mt-1">
                  Skor Confidence: ${escapeHtml(data.main_confidence_pct)}
                  <span class="text-secondary fw-normal ms-1">
                    (Human: ${escapeHtml(data.confidence_human_pct)} • AI: ${escapeHtml(data.confidence_ai_pct)})
                  </span>
                </div>
              </div>

              <div class="mb-2">
                <div class="fw-bold small text-dark mb-2">Ringkasan Prediksi Model</div>
                ${modelRowsHtml}
              </div>
            </div>

            ${renderFeedbackSection(data)}
          </div>
        </div>
      </div>

      <div class="bg-white rounded-4 border p-3 p-sm-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <h6 class="fw-bold text-dark mb-0">Visualisasi Area Penting (Grad-CAM &amp; Attention Rollout)</h6>
          ${xaiBadge}
        </div>
        <div class="row g-3">
          <div class="col-6 col-lg-3">
            <div class="rounded-3 border bg-light p-2.5 h-100">
              <div class="rounded-2 overflow-hidden bg-white border" style="aspect-ratio: 1 / 1;">
                <img src="${resnetUrl}" alt="Heatmap ResNet-50"
                  class="w-100 h-100 d-block" style="object-fit: cover;"
                  data-fallback="${imgUrl}"
                  onerror="if(this.dataset.fallback && this.src.indexOf(this.dataset.fallback)===-1){this.src=this.dataset.fallback;}">
              </div>
              <div class="fw-semibold small text-dark mt-2">Heatmap ResNet-50</div>
            </div>
          </div>

          <div class="col-6 col-lg-3">
            <div class="rounded-3 border bg-light p-2.5 h-100">
              <div class="rounded-2 overflow-hidden bg-white border" style="aspect-ratio: 1 / 1;">
                <img src="${effnetUrl}" alt="Heatmap EfficientNet-B3"
                  class="w-100 h-100 d-block" style="object-fit: cover;"
                  data-fallback="${imgUrl}"
                  onerror="if(this.dataset.fallback && this.src.indexOf(this.dataset.fallback)===-1){this.src=this.dataset.fallback;}">
              </div>
              <div class="fw-semibold small text-dark mt-2">Heatmap EfficientNet-B3</div>
            </div>
          </div>

          <div class="col-6 col-lg-3">
            <div class="rounded-3 border bg-light p-2.5 h-100">
              <div class="rounded-2 overflow-hidden bg-white border" style="aspect-ratio: 1 / 1;">
                <img src="${vitUrl}" alt="Heatmap ViT-B/16"
                  class="w-100 h-100 d-block" style="object-fit: cover;"
                  data-fallback="${imgUrl}"
                  onerror="if(this.dataset.fallback && this.src.indexOf(this.dataset.fallback)===-1){this.src=this.dataset.fallback;}">
              </div>
              <div class="fw-semibold small text-dark mt-2">Heatmap ViT-B/16</div>
            </div>
          </div>

          <div class="col-6 col-lg-3">
            <div class="rounded-3 border bg-light p-2.5 h-100 d-flex flex-column justify-content-between">
              <div class="fw-semibold small text-dark">Keterangan</div>
              <div class="d-flex align-items-center justify-content-center gap-2.5 my-auto py-2">
                <div class="rounded-pill" aria-hidden="true"
                  style="width: 11px; height: 96px; background: linear-gradient(to bottom, #dc2626, #f59e0b, #10b981, #2563eb);"></div>
                <div class="d-flex flex-column justify-content-between text-start" style="height: 96px;">
                  <span class="fw-semibold text-dark" style="font-size: 0.72rem;">Penting</span>
                  <span class="text-secondary" style="font-size: 0.72rem;">Kurang Penting</span>
                </div>
              </div>
              <div class="text-secondary" style="font-size: 0.7rem;">Skala aktivasi heatmap</div>
            </div>
          </div>
        </div>
      </div>
    `;
  }

  async function openDetailModalForButton(detailBtn) {
    if (!detailBtn) return;
    const id = Number(detailBtn.dataset.id || 0);
    const endpoint = detailBtn.dataset.endpoint || "../api/classification_detail.php";
    if (!id) return;

    renderLoadingState();
    forceShowDetailModal();

    try {
      const targetUrl = buildEndpointUrl(endpoint, { id });
      const response = await fetch(targetUrl, {
        credentials: "same-origin",
        headers: { "X-Requested-With": "XMLHttpRequest" },
      });
      const rawText = await response.text();
      let payload = null;
      try {
        payload = JSON.parse(rawText);
      } catch (_) {
        renderErrorState(`Format respons tidak valid (HTTP ${response.status}).`);
        return;
      }

      if (!response.ok || !payload || !payload.ok || !payload.data) {
        renderErrorState((payload && payload.message) || `Gagal memuat detail klasifikasi (HTTP ${response.status}).`);
        return;
      }

      renderDetailContent(payload.data);
    } catch (err) {
      const reason = err && err.message ? ` (${err.message})` : "";
      renderErrorState(`Koneksi ke server gagal saat mengambil detail klasifikasi${reason}.`);
    }
  }

  function bindDirectDetailButtons() {
    const buttons = document.querySelectorAll(".btn-ajax-detail");
    buttons.forEach((btn) => {
      if (btn.dataset.detailBound === "1") return;
      btn.dataset.detailBound = "1";
      btn.addEventListener("click", (event) => {
        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        openDetailModalForButton(btn);
      });
    });
  }

  function initUploadFeature() {
    const dropZone = document.getElementById("userDropZone");
    const fileInput = document.getElementById("userImageInput");
    const btnChoose = document.getElementById("btnUserChoose");
    const fileInfo = document.getElementById("userFileInfo");
    const processingBox = document.getElementById("userProcessing");
    const processingText = document.getElementById("userProcessingText");
    const alertBox = document.getElementById("userAlert");

    const maxBytes = 10 * 1024 * 1024;
    const allowedTypes = ["image/jpeg", "image/png"];
    const allowedExts = [".jpg", ".jpeg", ".png"];

    function showUploadAlert(message) {
      if (!alertBox) return;
      alertBox.textContent = message;
      alertBox.classList.remove("d-none");
    }

    function hideUploadAlert() {
      if (!alertBox) return;
      alertBox.textContent = "";
      alertBox.classList.add("d-none");
    }

    function setProcessing(isBusy, text = "Sedang menganalisis gambar...") {
      if (processingBox) {
        processingBox.classList.toggle("d-none", !isBusy);
        processingBox.classList.toggle("d-flex", isBusy);
      }
      if (processingText) {
        processingText.textContent = text;
      }
      if (btnChoose) {
        btnChoose.disabled = isBusy;
      }
      if (fileInput) {
        fileInput.disabled = isBusy;
      }
    }

    function isValidImageFile(file) {
      if (!file) return false;
      const lowerName = (file.name || "").toLowerCase();
      const hasValidExt = allowedExts.some((ext) => lowerName.endsWith(ext));
      const hasValidMime = allowedTypes.includes((file.type || "").toLowerCase());
      if (!hasValidExt && !hasValidMime) {
        showUploadAlert("Format file tidak didukung. Gunakan file JPG atau PNG.");
        return false;
      }
      if (file.size <= 0 || file.size > maxBytes) {
        showUploadAlert("Ukuran file melebihi batas maksimal 10MB.");
        return false;
      }
      return true;
    }

    async function uploadAndClassify(file) {
      if (!isValidImageFile(file)) return;

      hideUploadAlert();
      if (fileInfo) {
        const sizeMb = (file.size / (1024 * 1024)).toFixed(2);
        fileInfo.textContent = `File terpilih: ${file.name} (${sizeMb} MB)`;
      }

      setProcessing(true, "Mengunggah dan menganalisis gambar dengan model ensemble...");

      try {
        const formData = new FormData();
        formData.append("image", file);

        const response = await fetch(buildEndpointUrl("../api/predict.php"), {
          method: "POST",
          body: formData,
          headers: { "X-Requested-With": "XMLHttpRequest" },
        });

        const rawText = await response.text();
        let payload = null;
        try {
          payload = JSON.parse(rawText);
        } catch (_) {
          payload = null;
        }

        if (!response.ok || !payload || payload.ok === false) {
          const msg = (payload && (payload.message || payload.error)) || `Gagal memproses gambar (HTTP ${response.status}).`;
          showUploadAlert(msg);
          setProcessing(false);
          return;
        }

        const resultId = payload.id || payload.classification_id || (payload.data && (payload.data.id || payload.data.classification_id));
        if (payload.redirect_url) {
          window.location.href = payload.redirect_url;
          return;
        }
        if (resultId) {
          window.location.href = `classification_result.php?id=${encodeURIComponent(resultId)}`;
          return;
        }

        showUploadAlert("Klasifikasi selesai, tetapi ID hasil tidak ditemukan pada respons server.");
        setProcessing(false);
      } catch (_) {
        showUploadAlert("Tidak dapat terhubung ke server inferensi/API. Pastikan server aktif.");
        setProcessing(false);
      }
    }

    if (btnChoose && fileInput) {
      btnChoose.addEventListener("click", (e) => {
        e.stopPropagation();
        hideUploadAlert();
        fileInput.click();
      });
    }

    if (dropZone && fileInput) {
      dropZone.addEventListener("click", (e) => {
        if (e.target.closest("button, a, .alert")) return;
        hideUploadAlert();
        fileInput.click();
      });

      fileInput.addEventListener("change", () => {
        const file = fileInput.files && fileInput.files[0];
        if (file) {
          uploadAndClassify(file);
        }
        fileInput.value = "";
      });

      ["dragenter", "dragover"].forEach((eventName) => {
        dropZone.addEventListener(eventName, (e) => {
          e.preventDefault();
          e.stopPropagation();
          dropZone.classList.add("border-primary", "bg-primary", "bg-opacity-10");
        });
      });

      ["dragleave", "drop"].forEach((eventName) => {
        dropZone.addEventListener(eventName, (e) => {
          e.preventDefault();
          e.stopPropagation();
          dropZone.classList.remove("border-primary", "bg-primary", "bg-opacity-10");
        });
      });

      dropZone.addEventListener("drop", (e) => {
        const dt = e.dataTransfer;
        const file = dt && dt.files && dt.files[0];
        if (file) {
          uploadAndClassify(file);
        }
      });
    }
  }

  function initGlobalDelegation() {
    bindDirectDetailButtons();
    if (isDelegationBound) return;
    isDelegationBound = true;

    const modalEl = document.getElementById("classificationDetailModal");
    if (modalEl && modalEl.dataset.hiddenBound !== "1") {
      modalEl.dataset.hiddenBound = "1";
      modalEl.addEventListener("hidden.bs.modal", () => {
        forceHideDetailModal();
      });
    }

    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape") {
        const activeModal = document.getElementById("classificationDetailModal");
        if (activeModal && activeModal.classList.contains("show")) {
          event.preventDefault();
          forceHideDetailModal();
        }
      }
    });

    document.addEventListener(
      "click",
      async (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        // A. Buka Detail Modal via AJAX
        const detailBtn = target.closest(".btn-ajax-detail");
        if (detailBtn) {
          event.preventDefault();
          event.stopPropagation();
          event.stopImmediatePropagation();
          await openDetailModalForButton(detailBtn);
          return;
        }

        // Tutup modal lewat tombol close / data-bs-dismiss / backdrop / klik di luar .modal-content
        if (
          target.closest('#classificationDetailModal [data-bs-dismiss="modal"], #classificationDetailModal .btn-close, #manualDetailBackdrop, .modal-backdrop') ||
          (target.id === "classificationDetailModal" && !target.closest(".modal-content"))
        ) {
          event.preventDefault();
          event.stopPropagation();
          forceHideDetailModal();
          return;
        }

        // B. Simpan Feedback Prediksi
        const fbBtn = target.closest(".btn-feedback-action");
        if (fbBtn) {
          event.preventDefault();
          event.stopPropagation();

          const id = Number(fbBtn.dataset.id || 0);
          const feedback = String(fbBtn.dataset.feedback || "");
          if (!id || !["Correct", "Incorrect"].includes(feedback)) return;

          const container = fbBtn.closest(".pt-3, .feedback-box") || document;
          const statusEl = container.querySelector("#feedbackStatus") || document.getElementById("feedbackStatus");
          const allFbBtns = container.querySelectorAll(".btn-feedback-action");

          allFbBtns.forEach((b) => (b.disabled = true));
          try {
            const response = await fetch(buildEndpointUrl("../api/feedback.php"), {
              method: "POST",
              credentials: "same-origin",
              headers: {
                "Content-Type": "application/json",
                "X-Requested-With": "XMLHttpRequest",
              },
              body: JSON.stringify({ id, feedback }),
            });
            const rawText = await response.text();
            let payload = null;
            try {
              payload = JSON.parse(rawText);
            } catch (_) {
              payload = null;
            }

            if (response.ok && payload && payload.ok !== false) {
              allFbBtns.forEach((b) => {
                const val = b.dataset.feedback;
                if (val === "Correct") {
                  const isActive = feedback === "Correct";
                  setClassTokens(b, "btn-success", isActive);
                  setClassTokens(b, "btn-outline-success bg-white", !isActive);
                } else if (val === "Incorrect") {
                  const isActive = feedback === "Incorrect";
                  setClassTokens(b, "btn-danger", isActive);
                  setClassTokens(b, "btn-outline-danger bg-white", !isActive);
                }
              });
              if (statusEl) {
                statusEl.textContent = `Status tersimpan: ${feedback}`;
              }
              syncTableFeedbackBadge(id, feedback);
            } else if (statusEl) {
              statusEl.textContent = (payload && payload.message) || `Gagal menyimpan umpan balik (HTTP ${response.status}).`;
            }
          } catch (err) {
            if (statusEl) {
              const reason = err && err.message ? ` (${err.message})` : "";
              statusEl.textContent = `Gagal terhubung ke server saat menyimpan umpan balik${reason}.`;
            }
          } finally {
            allFbBtns.forEach((b) => (b.disabled = false));
          }
          return;
        }

        // C. Hapus Riwayat User
        const delBtn = target.closest(".btn-history-delete");
        if (delBtn) {
          event.preventDefault();
          event.stopPropagation();

          const id = Number(delBtn.dataset.id || 0);
          if (!id) return;

          if (!confirm(`Hapus data klasifikasi #${id}?`)) {
            return;
          }

          hideHistoryAlert();
          delBtn.disabled = true;
          try {
            const response = await fetch(buildEndpointUrl("../api/delete_classification.php"), {
              method: "POST",
              credentials: "same-origin",
              headers: {
                "Content-Type": "application/json",
                "X-Requested-With": "XMLHttpRequest",
              },
              body: JSON.stringify({ id }),
            });
            const rawText = await response.text();
            let payload = null;
            try {
              payload = JSON.parse(rawText);
            } catch (_) {
              payload = null;
            }

            if (response.ok && payload && payload.ok !== false) {
              const rowEl = delBtn.closest("tr");
              if (rowEl) rowEl.remove();
              const cardEl = delBtn.closest(".mobile-hist-card");
              if (cardEl) cardEl.remove();
              showHistoryAlert(payload.message || `Data klasifikasi #${id} berhasil dihapus.`, "success", 3000);
            } else {
              showHistoryAlert((payload && payload.message) || "Gagal menghapus data.", "danger", 3000);
              delBtn.disabled = false;
            }
          } catch (_) {
            showHistoryAlert("Gagal terhubung ke server saat menghapus data.", "danger", 3000);
            delBtn.disabled = false;
          }
        }
      },
      true,
    );
  }

  initGlobalDelegation();

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => {
      bindDirectDetailButtons();
      initUploadFeature();
    });
  } else {
    bindDirectDetailButtons();
    initUploadFeature();
  }
})();
