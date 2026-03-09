// ── API base URL — change port if needed, or set to full URL in production
var API_URL = 'http://localhost:5000';

var app = angular.module('APSApp', []);

app.controller('HomeCtrl', function ($scope, $http, $timeout, $interval) {

  // ── State ──────────────────────────────────────────────────
  $scope.page       = 1;
  $scope.nm         = "";
  $scope.tp         = "";
  $scope.frame      = 0;
  $scope.counter    = 3;
  $scope.loading    = false;
  $scope.loadingMsg = "Please wait...";
  $scope.formError  = "";
  $scope.frameError = "";
  $scope.cap_img    = "";
  $scope.frame_input= "";
  $scope.final_img  = "";
  $scope.restartPct = 100;  // progress bar for thank-you countdown

  var countdownInterval = null;
  var cameraStream      = null;
  var video             = null;
  var canvas            = null;

  // ── Init camera early (element exists in DOM even when hidden) ──
  $timeout(function () {
    video  = document.getElementById("video");
    canvas = document.getElementById("canvas");

    if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
      navigator.mediaDevices.getUserMedia({ video: { facingMode: "user", width: 300, height: 400 } })
        .then(function (stream) {
          cameraStream      = stream;
          video.srcObject   = stream;
        })
        .catch(function (err) {
          console.warn("Camera not available:", err);
        });
    }
  }, 200);

  // ── Page navigation ─────────────────────────────────────────
  $scope.pg_up = function () {

    $scope.formError  = "";
    $scope.frameError = "";

    // Page 2 → validate form
    if ($scope.page === 2) {
      if (!$scope.nm || $scope.nm.trim().length < 2) {
        $scope.formError = "Please enter your full name";
        return;
      }
      if (!$scope.tp || $scope.tp.replace(/\D/g,'').length < 10) {
        $scope.formError = "Please enter a valid 10-digit mobile number";
        return;
      }
      $scope.page = 3;
      return;
    }

    // Page 3 → validate frame, start countdown
    if ($scope.page === 3) {
      if ($scope.frame === 0) {
        $scope.frameError = "Please select a frame to continue";
        return;
      }
      $scope.counter = 3;
      $scope.page    = 4;
      startCountdown();
      return;
    }

    // Page 6 → save and finish
    if ($scope.page === 6) {
      saveAndFinish();
      return;
    }

    $scope.page++;
  };

  // ── Frame selection ──────────────────────────────────────────
  $scope.sel_frame = function (val) {
    $scope.frame = val;
    $scope.frame_input = (val === 1)
      ? "./img/frame1.png"
      : "./img/frame1.png";   // swap to frame2.jpg when available
  };

  // ── Countdown + capture ──────────────────────────────────────
  function startCountdown() {
    if (countdownInterval) { $interval.cancel(countdownInterval); }

    countdownInterval = $interval(function () {
      if ($scope.counter > 1) {
        $scope.counter--;
      } else {
        $interval.cancel(countdownInterval);
        $scope.counter = 0;            // hide overlay text
        capturePhoto();
      }
    }, 1000);
  }

  function capturePhoto() {
    if (!video || !canvas) {
      video  = document.getElementById("video");
      canvas = document.getElementById("canvas");
    }

    var ctx = canvas.getContext("2d");
    // Mirror to match selfie feel
    ctx.save();
    ctx.translate(canvas.width, 0);
    ctx.scale(-1, 1);
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
    ctx.restore();

    $scope.cap_img = canvas.toDataURL("image/png");
    $scope.page    = 5;
    // $interval already runs inside a digest — no $apply needed here

    $timeout(function () { composeImage(); }, 600);
  }

  // ── Compose final image using Canvas API ────────────────────
  //
  //  Frame compositing strategy:
  //   • PNG frame (transparent center) → draw photo FULL SIZE,
  //     frame overlaid on top — transparent hole reveals photo.
  //   • JPG frame (opaque white center) → draw photo INSET inside
  //     the frame's visible opening, then draw frame on top.
  //
  //  isPng() detects which strategy to use from the src extension.
  //
  function composeImage() {
    var W = 300, H = 400;
    var out = document.createElement('canvas');
    out.width  = W;
    out.height = H;
    var ctx = out.getContext('2d');

    function isPng(src) {
      return src && src.toLowerCase().indexOf('.png') !== -1;
    }

    function done() {
      $scope.final_img = out.toDataURL('image/png');
      $scope.page      = 6;
      $scope.$apply();
    }

    function drawWithFrame(photo) {
      if (!$scope.frame_input) {
        // No frame — just show the photo full size
        ctx.drawImage(photo, 0, 0, W, H);
        done();
        return;
      }

      var frame = new Image();

      frame.onload = function () {
        if (isPng($scope.frame_input)) {
          // ── PNG frame: photo fills canvas, transparent center shows through ──
          ctx.drawImage(photo, 0, 0, W, H);
          ctx.drawImage(frame, 0, 0, W, H);
        } else {
          // ── JPG frame: draw photo inset to fit inside the opaque frame opening ──
          // These insets match the floral border width of the current frame1.jpg.
          // Adjust if you switch to a different frame image.
          var padX = 38, padTop = 55, padBot = 55;
          ctx.drawImage(frame, 0, 0, W, H);                                   // frame first
          ctx.drawImage(photo, padX, padTop, W - padX*2, H - padTop - padBot); // photo inset
          ctx.drawImage(frame, 0, 0, W, H);                                   // frame again on top to cover photo edges
        }
        done();
      };

      frame.onerror = function () {
        // Frame failed to load — show photo only
        ctx.drawImage(photo, 0, 0, W, H);
        done();
      };

      frame.src = $scope.frame_input;
    }

    var photo = new Image();
    photo.onload  = function () { drawWithFrame(photo); };
    photo.onerror = function () {
      $scope.final_img = $scope.cap_img;
      $scope.page      = 6;
      $scope.$apply();
    };
    photo.src = $scope.cap_img;
  }

  // ── Save to server + SQL Server ──────────────────────────────
  function saveAndFinish() {
    $scope.loading    = true;
    $scope.loadingMsg = "Saving your photo...";

    var payload = {
      nm:       $scope.nm.trim(),
      tp:       $scope.tp.replace(/\D/g,''),
      finalImg: $scope.final_img      // matches SaveRequest.FinalImg in .NET
    };

    $http({
      method:  'POST',
      url:     API_URL + '/api/photobooth/save',
      data:    JSON.stringify(payload),
      headers: { 'Content-Type': 'application/json' },
      timeout: 30000     // 30 s – accounts for slow rural connections
    })
    .then(function (res) {
      console.log("Save OK:", res.data);
      onSaveDone();
    })
    .catch(function (err) {
      // Still proceed to thank-you; don't block user
      console.warn("Save error (proceeding anyway):", err);
      onSaveDone();
    });
  }

  function onSaveDone() {
    $scope.loading = false;
    $scope.page    = 7;

    // Animate progress bar from 100 → 0 over 5 s
    var totalMs  = 5000;
    var stepMs   = 100;
    var steps    = totalMs / stepMs;
    var decrement = 100 / steps;

    var pbInterval = $interval(function () {
      $scope.restartPct -= decrement;
      if ($scope.restartPct <= 0) {
        $interval.cancel(pbInterval);
        // Stop camera before reload
        if (cameraStream) {
          cameraStream.getTracks().forEach(function (t) { t.stop(); });
        }
        window.location.reload();
      }
    }, stepMs);
  }

});
