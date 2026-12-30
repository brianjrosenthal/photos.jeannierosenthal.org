// Selection board: add / remove / drag-to-reorder. Each change POSTs to a
// dedicated endpoint, which returns the refreshed board HTML fragment.
(function () {
  // Forms that ask before submitting.
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });

  var board = document.getElementById('selection-board');
  if (!board) return;
  var errorBox = document.getElementById('board-error');
  var dialog = document.getElementById('preview-dialog');
  var previewContent = document.getElementById('preview-content');

  function showError(message) {
    errorBox.textContent = message;
    errorBox.hidden = !message;
    if (message) errorBox.scrollIntoView({ block: 'nearest' });
  }

  function updateCurrentTabCount() {
    var count = board.querySelectorAll('#selected-grid .tile').length;
    var badge = document.querySelector('.category-tabs a.current .count');
    if (badge) badge.textContent = count;
  }

  /** POST to an endpoint and replace the board with the returned fragment. */
  function postBoardChange(endpoint, fields) {
    var body = new FormData();
    body.append('csrf_token', board.dataset.csrf);
    body.append('year', board.dataset.year);
    body.append('category', board.dataset.category);
    body.append('pool', board.dataset.pool);
    Object.keys(fields).forEach(function (name) {
      [].concat(fields[name]).forEach(function (value) { body.append(name, value); });
    });
    board.classList.add('is-saving');
    return fetch(endpoint, { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (response) {
        return response.text().then(function (text) {
          if (!response.ok) throw new Error(text || ('Error ' + response.status));
          board.innerHTML = text;
          showError('');
          updateCurrentTabCount();
        });
      })
      .catch(function (error) { showError(error.message); throw error; })
      .finally(function () { board.classList.remove('is-saving'); });
  }

  function selectedIds() {
    return Array.prototype.map.call(board.querySelectorAll('#selected-grid .tile'), function (tile) { return tile.dataset.mediaId; });
  }

  // Click a tile's number to send it to another position.
  function moveToPosition(tile, current) {
    var ids = selectedIds();
    var answer = window.prompt('Move to which position? (1 to ' + ids.length + ')', String(current));
    if (answer === null) return;
    var target = parseInt(answer, 10);
    if (!(target >= 1 && target <= ids.length) || String(target) !== answer.trim()) {
      showError('Enter a number from 1 to ' + ids.length + '.');
      return;
    }
    if (target === current) return;
    var id = tile.dataset.mediaId;
    ids.splice(ids.indexOf(id), 1);
    ids.splice(target - 1, 0, id);
    postBoardChange('/selections/reorder_ajax.php', { 'media_ids[]': ids }).catch(function () {});
  }

  board.addEventListener('click', function (event) {
    var positionButton = event.target.closest('#selected-grid .position');
    if (positionButton) {
      moveToPosition(positionButton.closest('.tile'), parseInt(positionButton.dataset.position, 10));
      return;
    }
    var actionButton = event.target.closest('.tile-action');
    if (actionButton) {
      var tile = actionButton.closest('.tile');
      var mediaId = tile.dataset.mediaId;
      if (actionButton.dataset.action === 'add') {
        postBoardChange('/selections/add_ajax.php', { media_id: mediaId }).catch(function () {});
        return;
      }
      // Remember where it was and how it was positioned, so the removal can be undone.
      var positionButton = tile.querySelector('.tile-position');
      var removal = {
        mediaId: mediaId,
        position: selectedIds().indexOf(mediaId) + 1,
        positioning: positionButton ? JSON.parse(positionButton.dataset.positioning) : null
      };
      postBoardChange('/selections/remove_ajax.php', { media_id: mediaId })
        .then(function () { removals.push(removal); showUndoBar(); })
        .catch(function () {});
      return;
    }
    var titleButton = event.target.closest('.tile-title');
    if (titleButton) {
      titleMediaId = titleButton.closest('.tile').dataset.mediaId;
      titleInput.value = titleButton.dataset.title;
      titleError.hidden = true;
      titleDialog.showModal();
      titleInput.select();
      return;
    }
    var trimButton = event.target.closest('.tile-trim');
    if (trimButton) {
      openTrimEditor(trimButton);
      return;
    }
    var positionButton = event.target.closest('.tile-position');
    if (positionButton) {
      openPositionEditor(positionButton);
      return;
    }
    var image = event.target.closest('.tile-image');
    if (image) {
      previewContent.innerHTML = '';
      var element = document.createElement(image.dataset.kind === 'video' ? 'video' : 'img');
      element.src = image.dataset.preview;
      if (image.dataset.kind === 'video') { element.controls = true; element.autoplay = true; }
      previewContent.appendChild(element);
      var download = document.createElement('a');
      download.href = image.dataset.original;
      download.download = '';
      download.className = 'preview-download';
      download.textContent = 'Download full resolution';
      previewContent.appendChild(download);
      dialog.showModal();
    }
  });

  dialog.addEventListener('click', function (event) { if (event.target.tagName !== 'VIDEO' && event.target.tagName !== 'A') dialog.close(); });
  dialog.addEventListener('close', function () { previewContent.innerHTML = ''; });

  // Title editor dialog.
  var titleDialog = document.getElementById('title-dialog');
  var titleInput = document.getElementById('title-input');
  var titleError = document.getElementById('title-error');
  var titleMediaId = null;
  document.getElementById('title-cancel').addEventListener('click', function () { titleDialog.close(); });
  document.getElementById('title-form').addEventListener('submit', function (event) {
    event.preventDefault();
    postBoardChange('/selections/save_title_ajax.php', { media_id: titleMediaId, title: titleInput.value })
      .then(function () { titleDialog.close(); })
      .catch(function (error) {
        showError('');                      // show it in the dialog, which covers the page
        titleError.textContent = error.message;
        titleError.hidden = false;
      });
  });

  // Undo for removals (Ctrl-Z / Cmd-Z, or the "Undo" bar). Kept until the page is left.
  var removals = [];
  var undoBar = document.getElementById('undo-bar');
  var undoText = document.getElementById('undo-text');

  function showUndoBar() {
    undoBar.hidden = removals.length === 0;
    undoText.textContent = removals.length === 1 ? '1 photo removed.' : removals.length + ' photos removed.';
  }

  function undoLastRemoval() {
    var removal = removals.pop();
    if (!removal) return;
    var fields = { media_id: removal.mediaId, position: removal.position };
    ['wide', 'narrow'].forEach(function (viewport) {
      var rule = removal.positioning && removal.positioning[viewport].custom;
      fields[viewport + '_fit'] = rule ? rule.fit : '';
      fields[viewport + '_scale'] = rule ? rule.scale : '';
      fields[viewport + '_center_x'] = rule ? rule.centerX : '';
      fields[viewport + '_center_y'] = rule ? rule.centerY : '';
      fields[viewport + '_max_crop'] = rule && rule.maxCrop != null ? rule.maxCrop : '';
    });
    postBoardChange('/selections/restore_ajax.php', fields)
      .catch(function () { removals.push(removal); })   // still undoable after an error
      .finally(showUndoBar);
  }

  document.getElementById('undo-button').addEventListener('click', undoLastRemoval);
  document.addEventListener('keydown', function (event) {
    if (!(event.ctrlKey || event.metaKey) || event.shiftKey || event.altKey || event.key.toLowerCase() !== 'z') return;
    var target = event.target;
    var typing = target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable);
    if (typing || document.querySelector('dialog[open]') || removals.length === 0) return;   // leave normal text undo alone
    event.preventDefault();
    undoLastRemoval();
  });

  // Trim editor for videos.
  var trimDialog = document.getElementById('trim-dialog');
  var trimVideo = document.getElementById('trim-video');
  var trimStart = document.getElementById('trim-start');
  var trimEnd = document.getElementById('trim-end');
  var trimError = document.getElementById('trim-error');
  var trimSummary = document.getElementById('trim-summary');
  var trimMediaId = null;
  var trimDuration = 0;
  var trimPreviewing = false;

  function formatTime(seconds) {
    var whole = Math.floor(seconds);
    var tenths = Math.round((seconds - whole) * 10) % 10;
    return Math.floor(whole / 60) + ':' + String(whole % 60).padStart(2, '0') + (tenths ? '.' + tenths : '');
  }
  function parseTime(text) {
    text = text.trim();
    if (text === '') return null;
    var m = /^(\d+):([0-5]?\d(?:\.\d+)?)$/.exec(text);
    if (m) return Number(m[1]) * 60 + Number(m[2]);
    return isNaN(Number(text)) ? NaN : Number(text);
  }
  function updateTrimSummary() {
    var start = parseTime(trimStart.value);
    var end = parseTime(trimEnd.value);
    if (isNaN(start) || isNaN(end)) { trimSummary.textContent = 'Use seconds (12.5) or minutes:seconds (1:05).'; return; }
    var from = start || 0;
    var to = end == null ? trimDuration : end;
    trimSummary.textContent = 'Plays ' + formatTime(from) + ' – ' + formatTime(to) + ' (' + Math.max(0, to - from).toFixed(1) + ' s of ' + trimDuration.toFixed(1) + ' s).';
  }

  function openTrimEditor(button) {
    trimMediaId = button.closest('.tile').dataset.mediaId;
    trimDuration = Number(button.dataset.duration) || 0;
    trimStart.value = button.dataset.start ? formatTime(Number(button.dataset.start)) : '';
    trimEnd.value = button.dataset.end ? formatTime(Number(button.dataset.end)) : '';
    trimError.hidden = true;
    trimPreviewing = false;
    trimVideo.src = button.dataset.video;
    trimVideo.addEventListener('loadedmetadata', function seekToStart() {
      trimVideo.removeEventListener('loadedmetadata', seekToStart);
      if (!trimDuration) trimDuration = trimVideo.duration || 0;
      var start = parseTime(trimStart.value);
      if (start) trimVideo.currentTime = start;
      updateTrimSummary();
    });
    updateTrimSummary();
    trimDialog.showModal();
  }

  document.getElementById('trim-set-start').addEventListener('click', function () { trimStart.value = formatTime(trimVideo.currentTime); updateTrimSummary(); });
  document.getElementById('trim-set-end').addEventListener('click', function () { trimEnd.value = formatTime(trimVideo.currentTime); updateTrimSummary(); });
  document.getElementById('trim-clear').addEventListener('click', function () { trimStart.value = ''; trimEnd.value = ''; updateTrimSummary(); });
  [trimStart, trimEnd].forEach(function (input) { input.addEventListener('input', updateTrimSummary); });
  document.getElementById('trim-preview').addEventListener('click', function () {
    var start = parseTime(trimStart.value);
    trimVideo.currentTime = isNaN(start) || start == null ? 0 : start;
    trimPreviewing = true;
    trimVideo.play();
  });
  trimVideo.addEventListener('timeupdate', function () {
    var end = parseTime(trimEnd.value);
    if (trimPreviewing && end != null && !isNaN(end) && trimVideo.currentTime >= end) { trimVideo.pause(); trimPreviewing = false; }
  });
  trimVideo.addEventListener('pause', function () { trimPreviewing = false; });
  document.getElementById('trim-cancel').addEventListener('click', function () { trimDialog.close(); });
  trimDialog.addEventListener('close', function () { trimVideo.pause(); trimVideo.removeAttribute('src'); trimVideo.load(); });
  document.getElementById('trim-form').addEventListener('submit', function (event) {
    event.preventDefault();
    postBoardChange('/selections/save_trim_ajax.php', { media_id: trimMediaId, start: trimStart.value, end: trimEnd.value })
      .then(function () { trimDialog.close(); })
      .catch(function (error) {
        showError('');
        trimError.textContent = error.message;
        trimError.hidden = false;
      });
  });

  // Position editor: one preview frame per viewport (wide = computer, narrow = phone).
  // The picture is laid out exactly as the public slideshow does it; dragging it
  // moves the point that is kept at the middle of the screen.
  var positionDialog = document.getElementById('position-dialog');
  var positionError = document.getElementById('position-error');
  var positionMediaId = null;
  var positioning = null;                       // {width, height, wide: {automatic, custom}, narrow: {...}}
  var panes = {};
  positionDialog.querySelectorAll('.position-pane').forEach(function (pane) {
    var viewport = pane.dataset.viewport;
    var p = panes[viewport] = {
      stage: pane.querySelector('.position-stage'),
      image: pane.querySelector('img'),
      radios: pane.querySelectorAll('input[type=radio]'),
      zoom: pane.querySelector('.position-zoom input'),
      zoomOutput: pane.querySelector('.position-zoom output'),
      crop: pane.querySelector('.position-crop input'),
      cropLabel: pane.querySelector('.position-crop'),
      cropOutput: pane.querySelector('.position-crop output'),
      shape: pane.querySelector('.position-shape select'),
      state: pane.querySelector('.position-state'),
      reset: pane.querySelector('.position-reset')
    };
    function customize() {                      // any hand change starts from what is shown now
      var entry = positioning[viewport];
      if (!entry.custom) {
        var a = entry.automatic;
        entry.custom = { fit: a.fit, scale: Math.round(effectiveZoom(viewport) * 100) / 100, centerX: a.centerX, centerY: a.centerY };
        if (a.maxCrop != null) entry.custom.maxCrop = a.maxCrop;
      }
      return entry.custom;
    }
    p.radios.forEach(function (radio) {
      radio.addEventListener('change', function () { customize().fit = radio.value; renderPane(viewport); });
    });
    p.zoom.addEventListener('input', function () { customize().scale = Number(p.zoom.value); renderPane(viewport); });
    p.crop.addEventListener('input', function () {
      var rule = customize();
      if (Number(p.crop.value) >= 100) delete rule.maxCrop; else rule.maxCrop = Number(p.crop.value) / 100;
      renderPane(viewport);
    });
    if (p.shape) {
      p.shape.addEventListener('change', function () {
        p.stage.style.height = Math.round(p.stage.clientWidth / Number(p.shape.value)) + 'px';
        renderPane(viewport);
      });
    }
    p.reset.addEventListener('click', function () { positioning[viewport].custom = null; renderPane(viewport); });

    var drag = null;
    p.stage.addEventListener('pointerdown', function (event) {
      var size = renderedSize(viewport);
      drag = { x: event.clientX, y: event.clientY, rule: Object.assign({}, currentRule(viewport)), size: size };
      p.stage.setPointerCapture(event.pointerId);
      event.preventDefault();
    });
    p.stage.addEventListener('pointermove', function (event) {
      if (!drag) return;
      var rule = customize();
      rule.centerX = clampCenter(drag.rule.centerX - (event.clientX - drag.x) / drag.size.width * 100, drag.size.width, p.stage.clientWidth);
      rule.centerY = clampCenter(drag.rule.centerY - (event.clientY - drag.y) / drag.size.height * 100, drag.size.height, p.stage.clientHeight);
      renderPane(viewport);
    });
    ['pointerup', 'pointercancel'].forEach(function (name) { p.stage.addEventListener(name, function () { drag = null; }); });
  });

  function currentRule(viewport) { return positioning[viewport].custom || positioning[viewport].automatic; }

  /**
   * The zoom on top of the fit. An automatic "whole picture" rule carries the box
   * around the faces (keep) instead of a fixed zoom: zoom in as far as that box
   * still fits, at most maxScale and never past filling the frame. Same sum as
   * layoutMedia() in the public slideshow.
   */
  function effectiveZoom(viewport) {
    var stage = panes[viewport].stage;
    var rule = currentRule(viewport);
    if (rule.fit !== 'contain' || !rule.keep) return Number(rule.scale) || 1;
    var sx = stage.clientWidth / positioning.width;
    var sy = stage.clientHeight / positioning.height;
    var s = Math.min(sx, sy);
    var keepWidth = (rule.keep[2] - rule.keep[0]) / 100 * positioning.width * s;
    var keepHeight = (rule.keep[3] - rule.keep[1]) / 100 * positioning.height * s;
    return Math.max(1, Math.min(rule.maxScale || 1, Math.max(sx, sy) / s, stage.clientWidth / keepWidth, stage.clientHeight / keepHeight));
  }

  /** Same sum as layoutMedia() in the public slideshow. */
  function renderedSize(viewport) {
    var stage = panes[viewport].stage;
    var rule = currentRule(viewport);
    var sx = stage.clientWidth / positioning.width;
    var sy = stage.clientHeight / positioning.height;
    var s = rule.fit === 'cover' ? Math.max(sx, sy) : Math.min(sx, sy);
    if (rule.fit === 'cover' && rule.maxCrop != null) {
      var keep = 1 - rule.maxCrop;   // at least this share of each side stays visible
      s = Math.max(Math.min(sx, sy), Math.min(s, sx / keep, sy / keep));
    }
    s *= effectiveZoom(viewport);
    return { width: positioning.width * s, height: positioning.height * s };
  }

  /** Keeps the center where the picture still covers the frame (same clamp as the site). */
  function clampCenter(center, rendered, stage) {
    if (rendered <= stage) return 50;
    var half = stage / 2 / rendered * 100;
    return Math.round(Math.min(Math.max(center, half), 100 - half) * 10) / 10;
  }

  function renderPane(viewport) {
    var p = panes[viewport];
    var rule = currentRule(viewport);
    var size = renderedSize(viewport);
    function place(rendered, stage, center) {
      if (rendered >= stage - 0.5) return -Math.min(Math.max(center / 100 * rendered - stage / 2, 0), rendered - stage);
      return (stage - rendered) / 2;
    }
    p.image.style.width = size.width + 'px';
    p.image.style.height = size.height + 'px';
    p.image.style.transform = 'translate(' + place(size.width, p.stage.clientWidth, rule.centerX) + 'px,' + place(size.height, p.stage.clientHeight, rule.centerY) + 'px)';
    p.radios.forEach(function (radio) { radio.checked = radio.value === rule.fit; });
    var crop = rule.maxCrop == null ? 100 : Math.round(rule.maxCrop * 100);
    p.crop.value = crop;
    p.cropOutput.textContent = crop >= 100 ? 'no limit' : crop + '%';
    p.cropLabel.hidden = rule.fit !== 'cover';
    var zoom = effectiveZoom(viewport);
    p.zoom.value = zoom;
    p.zoomOutput.textContent = zoom.toFixed(2) + '×';
    var isCustom = Boolean(positioning[viewport].custom);
    p.state.textContent = isCustom ? '· custom' : '· automatic';
    p.reset.disabled = !isCustom;
  }

  function openPositionEditor(button) {
    positionMediaId = button.closest('.tile').dataset.mediaId;
    positioning = JSON.parse(button.dataset.positioning);
    positionError.hidden = true;
    positionDialog.showModal();
    Object.keys(panes).forEach(function (viewport) {
      panes[viewport].image.src = button.dataset.image;
      renderPane(viewport);
    });
  }

  document.getElementById('position-cancel').addEventListener('click', function () { positionDialog.close(); });
  document.getElementById('position-form').addEventListener('submit', function (event) {
    event.preventDefault();
    var fields = { media_id: positionMediaId };
    Object.keys(panes).forEach(function (viewport) {
      var rule = positioning[viewport].custom;
      fields[viewport + '_fit'] = rule ? rule.fit : '';
      fields[viewport + '_scale'] = rule ? rule.scale : '';
      fields[viewport + '_center_x'] = rule ? rule.centerX : '';
      fields[viewport + '_center_y'] = rule ? rule.centerY : '';
      fields[viewport + '_max_crop'] = rule && rule.maxCrop != null ? rule.maxCrop : '';
    });
    postBoardChange('/selections/save_position_ajax.php', fields)
      .then(function () { positionDialog.close(); })
      .catch(function (error) {
        showError('');
        positionError.textContent = error.message;
        positionError.hidden = false;
      });
  });

  // Drag to reorder within the selected grid.
  var dragged = null;
  var orderBeforeDrag = '';

  function clearDropTargets() {
    board.querySelectorAll('.is-drop-target').forEach(function (tile) { tile.classList.remove('is-drop-target'); });
  }

  board.addEventListener('dragstart', function (event) {
    var tile = event.target.closest('#selected-grid .tile');
    if (!tile) return;
    dragged = tile;
    orderBeforeDrag = selectedIds().join(',');
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', tile.dataset.mediaId);
    setTimeout(function () { tile.classList.add('is-dragging'); }, 0);
  });

  board.addEventListener('dragover', function (event) {
    if (!dragged) return;
    var target = event.target.closest('#selected-grid .tile');
    if (!target) return;
    event.preventDefault();
    if (target === dragged) return;
    clearDropTargets();
    target.classList.add('is-drop-target');
    var box = target.getBoundingClientRect();
    var after = event.clientX > box.left + box.width / 2;
    target.parentNode.insertBefore(dragged, after ? target.nextSibling : target);
  });

  board.addEventListener('drop', function (event) { if (dragged) event.preventDefault(); });

  board.addEventListener('dragend', function () {
    if (!dragged) return;
    dragged.classList.remove('is-dragging');
    clearDropTargets();
    dragged = null;
    var ids = selectedIds();
    if (ids.join(',') === orderBeforeDrag) return;
    postBoardChange('/selections/reorder_ajax.php', { 'media_ids[]': ids })
      .catch(function () { window.setTimeout(function () { window.location.reload(); }, 2500); });
  });
})();
