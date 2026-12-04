<?php
require_once __DIR__.'/includes/db.php';
require_once __DIR__.'/includes/functions.php';
requireVerified();
$u=currentUser();
if(!isProvider()){http_response_code(403);exit('Only providers can use the live camera.');}

$pageTitle='Live Camera | AgriCycle';
require __DIR__.'/includes/header.php';
?>
<main class="dashboard-page"><div class="container">
  <div class="page-heading"><div><p class="eyebrow-text">ESP32-CAM</p><h1>Live camera</h1><p class="text-muted mb-0">View the local camera and save snapshots to your private inbox.</p></div><a class="btn btn-outline-green" href="camera_inbox.php">Saved photos</a></div>
  <section class="table-card p-4">
    <p class="text-muted">Connect this computer to the <strong>AgriCycle-Camera</strong> Wi-Fi network from the ESP32-CAM, then connect to the stream below.</p>
    <div class="camera-preview-frame">
      <img id="liveCamera" alt="Live feed from the AgriCycle ESP32 camera">
      <div id="cameraPlaceholder" class="camera-preview-placeholder">Connect to the camera to start its live feed.</div>
    </div>
    <div class="d-flex flex-wrap gap-2 mt-3">
      <button class="btn btn-outline-green" id="connectCamera" type="button">Connect camera</button>
      <button class="btn btn-green" id="captureCamera" type="button" disabled>Take and save photo</button>
      <a class="btn btn-light" href="camera_inbox.php">Open saved photos</a>
    </div>
    <p id="cameraStatus" class="small text-muted mt-3 mb-0" role="status" aria-live="polite">Camera not connected.</p>
    <form id="cameraCaptureForm" method="post" action="camera_save_capture.php" class="d-none"><?=csrfField()?></form>
    <canvas id="cameraCanvas" class="d-none"></canvas>
  </section>
</div></main>
<script>
(() => {
  const streamUrl = 'http://192.168.4.1:81/stream';
  const image = document.getElementById('liveCamera');
  const placeholder = document.getElementById('cameraPlaceholder');
  const connectButton = document.getElementById('connectCamera');
  const captureButton = document.getElementById('captureCamera');
  const status = document.getElementById('cameraStatus');
  const form = document.getElementById('cameraCaptureForm');
  const canvas = document.getElementById('cameraCanvas');
  const context = canvas.getContext('2d');

  connectButton.addEventListener('click', () => {
    captureButton.disabled = true;
    status.textContent = 'Connecting to the ESP32 camera...';
    placeholder.hidden = false;
    image.crossOrigin = 'anonymous';
    image.onload = () => {
      placeholder.hidden = true;
      captureButton.disabled = false;
      status.textContent = 'Live camera connected.';
    };
    image.onerror = () => {
      captureButton.disabled = true;
      placeholder.hidden = false;
      status.textContent = 'Could not load the camera. Join its Wi-Fi and try again.';
    };
    image.src = streamUrl + '?t=' + Date.now();
  });

  captureButton.addEventListener('click', () => {
    if (!image.naturalWidth || !image.naturalHeight) {
      status.textContent = 'Wait for the camera feed, then try again.';
      return;
    }

    captureButton.disabled = true;
    canvas.width = image.naturalWidth;
    canvas.height = image.naturalHeight;
    try {
      context.drawImage(image, 0, 0, canvas.width, canvas.height);
    } catch (error) {
      captureButton.disabled = false;
      status.textContent = 'The browser could not read the camera frame. Check that the camera firmware allows this AgriCycle page.';
      return;
    }

    canvas.toBlob(async (blob) => {
      if (!blob) {
        captureButton.disabled = false;
        status.textContent = 'Could not create a photo from this camera frame.';
        return;
      }
      if (blob.size > 5 * 1024 * 1024) {
        captureButton.disabled = false;
        status.textContent = 'This photo is larger than 5 MB. Lower the camera resolution and try again.';
        return;
      }

      const data = new FormData(form);
      data.append('capture_image', blob, 'agricycle-camera.jpg');
      try {
        const response = await fetch(form.action, {method: 'POST', body: data, credentials: 'same-origin'});
        const result = await response.json();
        if (!response.ok || !result.ok) {
          throw new Error(result.error || 'Photo could not be saved.');
        }
        status.textContent = 'Photo saved to your inbox. You can take another or open saved photos.';
      } catch (error) {
        status.textContent = error.message || 'Photo could not be saved. Refresh the page and try again.';
      } finally {
        captureButton.disabled = false;
      }
    }, 'image/jpeg', 0.88);
  });
})();
</script>
<?php require __DIR__.'/includes/footer.php';?>
