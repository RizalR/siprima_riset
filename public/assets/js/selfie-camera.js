(function () {
  'use strict';

  const MAX_BYTES = 1024 * 1024;
  const SELFIE_TYPES = new Set(['foto_selfie', 'foto_pemohon']);
  let activeInput = null;
  let stream = null;
  let facingMode = 'user';
  let capturedBlob = null;

  function addStyles() {
    const style = document.createElement('style');
    style.textContent = `
      .selfie-camera-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:8px}
      .selfie-camera-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;border:0;border-radius:7px;padding:9px 13px;background:#0f766e;color:#fff;font-weight:600;cursor:pointer}
      .selfie-camera-btn.secondary{background:#475569}.selfie-camera-btn:disabled{opacity:.55;cursor:not-allowed}
      .selfie-camera-overlay{position:fixed;inset:0;z-index:10000;display:none;align-items:center;justify-content:center;padding:16px;background:rgba(15,23,42,.78)}
      .selfie-camera-overlay.open{display:flex}.selfie-camera-dialog{width:min(560px,100%);max-height:95vh;overflow:auto;background:#fff;border-radius:14px;padding:16px;box-shadow:0 20px 50px rgba(0,0,0,.35)}
      .selfie-camera-header{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px}.selfie-camera-header h3{margin:0;font-size:19px}
      .selfie-camera-close{border:0;background:#e2e8f0;border-radius:50%;width:36px;height:36px;cursor:pointer;font-size:21px}
      .selfie-camera-stage{position:relative;overflow:hidden;border-radius:10px;background:#020617;aspect-ratio:3/4}.selfie-camera-stage video,.selfie-camera-stage img{width:100%;height:100%;object-fit:cover;display:block}
      .selfie-camera-stage video.front{transform:scaleX(-1)}.selfie-camera-stage img{display:none}.selfie-camera-message{margin:10px 0;color:#475569;font-size:13px}
      .selfie-camera-controls{display:flex;justify-content:center;gap:8px;flex-wrap:wrap;margin-top:12px}.selfie-camera-error{color:#b91c1c;font-weight:600}
      @media(max-width:600px){.selfie-camera-dialog{padding:12px}.selfie-camera-stage{max-height:68vh}}
    `;
    document.head.appendChild(style);
  }

  function buildModal() {
    const overlay = document.createElement('div');
    overlay.className = 'selfie-camera-overlay';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.setAttribute('aria-label', 'Ambil foto selfie');
    overlay.innerHTML = `
      <div class="selfie-camera-dialog">
        <div class="selfie-camera-header"><h3>Ambil Foto Selfie</h3><button type="button" class="selfie-camera-close" aria-label="Tutup">&times;</button></div>
        <div class="selfie-camera-stage"><video autoplay muted playsinline></video><img alt="Pratinjau foto selfie"></div>
        <p class="selfie-camera-message">Pastikan wajah dan dokumen yang dipegang terlihat jelas.</p>
        <div class="selfie-camera-controls">
          <button type="button" class="selfie-camera-btn switch">Ganti Kamera</button>
          <button type="button" class="selfie-camera-btn capture">Ambil Foto</button>
          <button type="button" class="selfie-camera-btn secondary retry" hidden>Foto Ulang</button>
          <button type="button" class="selfie-camera-btn use" hidden>Gunakan Foto</button>
          <button type="button" class="selfie-camera-btn secondary device" hidden>Kamera Perangkat</button>
        </div>
      </div>`;
    document.body.appendChild(overlay);
    overlay.querySelector('.selfie-camera-close').addEventListener('click', closeCamera);
    overlay.addEventListener('click', function (event) { if (event.target === overlay) closeCamera(); });
    overlay.querySelector('.switch').addEventListener('click', switchCamera);
    overlay.querySelector('.capture').addEventListener('click', capturePhoto);
    overlay.querySelector('.retry').addEventListener('click', retryPhoto);
    overlay.querySelector('.use').addEventListener('click', usePhoto);
    overlay.querySelector('.device').addEventListener('click', function () {
      const input = activeInput;
      closeCamera();
      if (input) input.click();
    });
    return overlay;
  }

  let modal;
  function stopStream() {
    if (stream) stream.getTracks().forEach(function (track) { track.stop(); });
    stream = null;
    if (modal) modal.querySelector('video').srcObject = null;
  }

  async function startCamera() {
    const video = modal.querySelector('video');
    const message = modal.querySelector('.selfie-camera-message');
    stopStream();
    capturedBlob = null;
    video.style.display = 'block';
    modal.querySelector('img').style.display = 'none';
    modal.querySelector('.capture').hidden = false;
    modal.querySelector('.switch').hidden = false;
    modal.querySelector('.retry').hidden = true;
    modal.querySelector('.use').hidden = true;
    modal.querySelector('.device').hidden = true;
    video.classList.toggle('front', facingMode === 'user');
    message.classList.remove('selfie-camera-error');
    message.textContent = 'Pastikan wajah dan dokumen yang dipegang terlihat jelas.';
    try {
      stream = await navigator.mediaDevices.getUserMedia({
        audio: false,
        video: { facingMode: { ideal: facingMode }, width: { ideal: 1280 }, height: { ideal: 1600 } }
      });
      video.srcObject = stream;
      await video.play();
    } catch (error) {
      message.classList.add('selfie-camera-error');
      message.textContent = 'Kamera tidak dapat dibuka. Izinkan akses kamera atau gunakan tombol kamera perangkat.';
      modal.querySelector('.capture').hidden = true;
      modal.querySelector('.switch').hidden = true;
      modal.querySelector('.device').hidden = false;
    }
  }

  function openCamera(input) {
    activeInput = input;
    facingMode = 'user';
    modal.classList.add('open');
    document.body.style.overflow = 'hidden';
    startCamera();
  }

  function closeCamera() {
    stopStream();
    capturedBlob = null;
    modal.classList.remove('open');
    document.body.style.overflow = '';
  }

  function switchCamera() {
    facingMode = facingMode === 'user' ? 'environment' : 'user';
    startCamera();
  }

  function canvasToBlob(canvas, quality) {
    return new Promise(function (resolve) { canvas.toBlob(resolve, 'image/jpeg', quality); });
  }

  async function capturePhoto() {
    const video = modal.querySelector('video');
    if (!video.videoWidth || !video.videoHeight) return;
    const maxSide = 1600;
    const scale = Math.min(1, maxSide / Math.max(video.videoWidth, video.videoHeight));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(video.videoWidth * scale);
    canvas.height = Math.round(video.videoHeight * scale);
    const context = canvas.getContext('2d');
    if (facingMode === 'user') {
      context.translate(canvas.width, 0);
      context.scale(-1, 1);
    }
    context.drawImage(video, 0, 0, canvas.width, canvas.height);
    let quality = 0.86;
    capturedBlob = await canvasToBlob(canvas, quality);
    while (capturedBlob && capturedBlob.size > MAX_BYTES && quality > 0.42) {
      quality -= 0.08;
      capturedBlob = await canvasToBlob(canvas, quality);
    }
    if (!capturedBlob || capturedBlob.size > MAX_BYTES) {
      const message = modal.querySelector('.selfie-camera-message');
      message.classList.add('selfie-camera-error');
      message.textContent = 'Foto masih terlalu besar. Silakan foto ulang dari jarak yang sesuai.';
      return;
    }
    const preview = modal.querySelector('img');
    preview.src = URL.createObjectURL(capturedBlob);
    preview.style.display = 'block';
    video.style.display = 'none';
    stopStream();
    modal.querySelector('.capture').hidden = true;
    modal.querySelector('.switch').hidden = true;
    modal.querySelector('.retry').hidden = false;
    modal.querySelector('.use').hidden = false;
    modal.querySelector('.selfie-camera-message').textContent = 'Periksa foto. Gunakan jika wajah dan dokumen sudah terlihat jelas.';
  }

  function retryPhoto() { startCamera(); }

  function usePhoto() {
    if (!activeInput || !capturedBlob) return;
    const file = new File([capturedBlob], 'foto_selfie_' + Date.now() + '.jpg', { type: 'image/jpeg' });
    const transfer = new DataTransfer();
    transfer.items.add(file);
    activeInput.files = transfer.files;
    activeInput.dispatchEvent(new Event('change', { bubbles: true }));
    closeCamera();
  }

  function findSelfieInputs() {
    document.querySelectorAll('select[name="doc_type[]"]').forEach(function (select) {
      const selectedValue = select.value || (select.querySelector('option[selected]') || {}).value;
      if (!SELFIE_TYPES.has(selectedValue)) return;
      const group = select.closest('.file-input-group') || select.parentElement;
      const input = group && group.querySelector('input[type="file"]');
      if (!input || input.dataset.selfieCameraReady === '1') return;
      input.dataset.selfieCameraReady = '1';
      input.setAttribute('accept', 'image/jpeg,image/png');
      input.setAttribute('capture', 'user');
      const actions = document.createElement('div');
      actions.className = 'selfie-camera-actions';
      const cameraButton = document.createElement('button');
      cameraButton.type = 'button';
      cameraButton.className = 'selfie-camera-btn';
      cameraButton.textContent = '📷 Buka Kamera';
      const cameraSupported = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
      cameraButton.disabled = !cameraSupported;
      cameraButton.textContent = cameraSupported ? '📷 Buka Kamera' : 'Kamera Web Tidak Didukung';
      if (cameraSupported) cameraButton.addEventListener('click', function () { openCamera(input); });
      actions.appendChild(cameraButton);
      const wrapper = input.closest('.file-wrapper');
      (wrapper || input).insertAdjacentElement('afterend', actions);
      if (cameraSupported && wrapper) wrapper.hidden = true;
      const originalLabel = group.querySelector('label[for="' + input.id + '"]');
      if (originalLabel) originalLabel.textContent = 'Kamera Perangkat';
    });
  }

  function initialize() {
    if (modal) return;
    addStyles();
    modal = buildModal();
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      document.documentElement.classList.add('selfie-camera-unsupported');
    }
    findSelfieInputs();
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && modal.classList.contains('open')) closeCamera();
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
  else initialize();
})();
