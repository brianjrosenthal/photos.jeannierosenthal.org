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

  board.addEventListener('click', function (event) {
    var actionButton = event.target.closest('.tile-action');
    if (actionButton) {
      var mediaId = actionButton.closest('.tile').dataset.mediaId;
      var endpoint = actionButton.dataset.action === 'add' ? '/selections/add_ajax.php' : '/selections/remove_ajax.php';
      postBoardChange(endpoint, { media_id: mediaId }).catch(function () {});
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
