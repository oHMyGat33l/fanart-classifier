document.addEventListener("DOMContentLoaded", () => {
  const dropZone = document.getElementById("dropZone");
  const uploadForm = document.getElementById("uploadForm");
  const fileInput = document.getElementById("imageInput");
  const btnChoose = document.getElementById("btnChoose");
  const fileInfo = document.getElementById("fileInfo");
  const errorBox = document.getElementById("errorBox");
  const processingBox = document.getElementById("processingBox");
  const processingText = document.getElementById("processingText");

  const resultSection = document.getElementById("resultSection");
  const resultThumb = document.getElementById("resultThumb");
  const resultHeadline = document.getElementById("resultHeadline");
  const resultConfidence = document.getElementById("resultConfidence");
  const resultPill = document.getElementById("resultPill");

  const MAX_SIZE = 10 * 1024 * 1024; // 10 MB
  const ALLOWED_TYPES = ["image/jpeg", "image/png"];
  const ALLOWED_EXTS = [".jpg", ".jpeg", ".png"];
  let isProcessing = false;

  function showError(msg) {
    if (!errorBox) return;
    errorBox.textContent = msg || "";
    errorBox.hidden = !msg;
  }

  function setProcessingState(active, text = "Sedang menganalisis gambar...") {
    isProcessing = active;
    if (btnChoose) btnChoose.disabled = active;
    if (processingText) processingText.textContent = text;
    if (processingBox) processingBox.hidden = !active;
    if (uploadForm) uploadForm.classList.toggle("dragover", active);
  }

  function isValidImageFile(file) {
    if (!file) return false;
    const lowerName = (file.name || "").toLowerCase();
    const extValid = ALLOWED_EXTS.some((ext) => lowerName.endsWith(ext));
    const mimeValid = ALLOWED_TYPES.includes(file.type);
    return extValid || mimeValid;
  }

  function resetInputState() {
    if (fileInput) fileInput.value = "";
  }

  async function runAutoClassify(file) {
    if (!file || isProcessing) return;

    showError("");

    if (!isValidImageFile(file)) {
      resetInputState();
      if (fileInfo) fileInfo.textContent = "";
      showError("Format file tidak valid. Gunakan JPG atau PNG.");
      return;
    }

    if (file.size > MAX_SIZE) {
      resetInputState();
      if (fileInfo) fileInfo.textContent = "";
      showError("Ukuran file melebihi batas maksimal 10 MB.");
      return;
    }

    const sizeMb = (file.size / (1024 * 1024)).toFixed(2);
    if (fileInfo) {
      fileInfo.textContent = `File terpilih: ${file.name} (${sizeMb} MB)`;
    }

    setProcessingState(true, `Sedang menganalisis ${file.name}...`);

    try {
      const formData = new FormData();
      formData.append("image", file);

      const response = await fetch("api/predict.php", {
        method: "POST",
        body: formData,
      });

      const rawText = await response.text();
      let data;
      try {
        data = JSON.parse(rawText);
      } catch {
        throw new Error(`Respons server tidak valid: ${rawText.slice(0, 180)}`);
      }

      if (!response.ok || !data.success) {
        throw new Error(data.message || "Gagal memproses klasifikasi gambar.");
      }

      const isHuman = data.predicted_label === "human";
      const rawConf = isHuman ? Number(data.confidence_human) : Number(data.confidence_ai);
      const mainConf = Number.isFinite(rawConf) ? (rawConf * 100).toFixed(2) : "0.00";

      if (resultThumb && data.image_url) {
        resultThumb.src = `${data.image_url}?t=${Date.now()}`;
        resultThumb.alt = `Preview ${file.name}`;
      }

      if (resultHeadline) {
        resultHeadline.textContent = isHuman ? "Gambar ini Buatan Manusia (HUMAN)" : "Gambar ini Buatan AI (AI)";
      }

      if (resultConfidence) {
        resultConfidence.textContent = `Tingkat keyakinan: ${mainConf}%`;
      }

      if (resultPill) {
        resultPill.textContent = isHuman ? "Buatan Manusia (HUMAN)" : "Buatan AI (AI)";
        resultPill.className = `result-pill ${isHuman ? "is-human" : "is-ai"}`;
      }

      if (fileInfo) {
        fileInfo.textContent = `Selesai: ${file.name} (${sizeMb} MB)`;
      }

      if (resultSection) {
        resultSection.hidden = false;
        resultSection.scrollIntoView({ behavior: "smooth", block: "nearest" });
      }
    } catch (err) {
      if (fileInfo) fileInfo.textContent = "";
      showError(err.message || "Terjadi kesalahan saat menganalisis gambar.");
    } finally {
      setProcessingState(false);
      resetInputState();
    }
  }

  // Status awal saat halaman dimuat
  resetInputState();
  showError("");
  setProcessingState(false);
  if (resultSection) resultSection.hidden = true;

  if (btnChoose && fileInput) {
    btnChoose.addEventListener("click", () => {
      if (!isProcessing) fileInput.click();
    });
  }

  if (fileInput) {
    fileInput.addEventListener("change", (e) => {
      const file = e.target.files && e.target.files[0];
      if (file) runAutoClassify(file);
    });
  }

  // Cegah browser membuka file jika di-drop di luar area dropZone
  window.addEventListener("dragover", (e) => e.preventDefault());
  window.addEventListener("drop", (e) => e.preventDefault());

  if (dropZone) {
    ["dragenter", "dragover"].forEach((evtName) => {
      dropZone.addEventListener(evtName, (e) => {
        e.preventDefault();
        if (!isProcessing && uploadForm) {
          uploadForm.classList.add("dragover");
        }
      });
    });

    ["dragleave", "drop"].forEach((evtName) => {
      dropZone.addEventListener(evtName, (e) => {
        e.preventDefault();
        if (!isProcessing && uploadForm) {
          uploadForm.classList.remove("dragover");
        }
      });
    });

    dropZone.addEventListener("drop", (e) => {
      const file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
      if (file && !isProcessing) {
        runAutoClassify(file);
      }
    });
  }
});
