(function () {
  'use strict';

  if (window.matchMedia && window.matchMedia('(max-width: 720px)').matches) {
    Array.prototype.forEach.call(document.querySelectorAll('details.menu-card'), function (menuCard) { menuCard.open = false; });
  }

  function setMessageText(element, text) {
    element.textContent = text;
    element.style.whiteSpace = String(text).indexOf('\n') >= 0 ? 'pre-line' : '';
  }

  var uiTextById = {};
  try {
    uiTextById = JSON.parse((document.getElementById('ui-text') || {}).textContent || '{}');
  } catch (parseError) {
    uiTextById = {};
  }

  var uiSettings = {};
  try {
    uiSettings = JSON.parse((document.getElementById('ui-settings') || {}).textContent || '{}');
  } catch (parseError) {
    uiSettings = {};
  }

  function M(textId, placeholderValues) {
    var displayText = Object.prototype.hasOwnProperty.call(uiTextById, textId) ? uiTextById[textId] : textId;
    Object.keys(placeholderValues || {}).forEach(function (placeholderName) {
      displayText = displayText.split('{' + placeholderName + '}').join(String(placeholderValues[placeholderName]));
    });
    return displayText;
  }

  function randomHex(bytes) {
    var a = new Uint8Array(bytes);
    window.crypto.getRandomValues(a);
    return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(uiSettings.hexRadix)).slice(-uiSettings.hexByteDigits); }).join('');
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.toggle-password');
    if (!btn) { return; }
    var input = document.getElementById(btn.getAttribute('data-target'));
    if (!input) { return; }
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.textContent = show ? M('hide') : M('show');
  });

  function showCopyResult(button, resultText) {
    var resultLabel = button.parentNode.querySelector('.copy-result');
    if (resultLabel) { setMessageText(resultLabel, resultText); }
  }
  document.addEventListener('click', function (e) {
    var copyButton = e.target.closest('.copy-text');
    if (!copyButton) { return; }
    var copySource = document.getElementById(copyButton.getAttribute('data-copy-from'));
    if (!copySource) { return; }
    var copyValue;
    if (copySource.value !== undefined) {
      copyValue = copySource.value;
    } else if (copySource.querySelector('li')) {
      copyValue = Array.prototype.map.call(copySource.querySelectorAll('li'), function (listItem) { return listItem.textContent.trim(); }).join('\n');
    } else {
      copyValue = copySource.textContent.trim();
    }
    if (!copyValue) {
      showCopyResult(copyButton, M('nothing_to_copy'));
      return;
    }
    var onCopied = function () { showCopyResult(copyButton, M('copied')); };
    var copyByCommand = function () {
      var copyHolder = document.createElement('span');
      copyHolder.textContent = copyValue;
      copyHolder.style.whiteSpace = 'pre';
      copyHolder.style.position = 'fixed';
      copyHolder.style.top = '0';
      copyHolder.style.left = '0';
      copyHolder.style.opacity = '0';
      copyHolder.style.userSelect = 'text';
      copyHolder.style.webkitUserSelect = 'text';
      document.body.appendChild(copyHolder);
      var pageSelection = window.getSelection();
      var copyRange = document.createRange();
      copyRange.selectNodeContents(copyHolder);
      pageSelection.removeAllRanges();
      pageSelection.addRange(copyRange);
      var isCopied = false;
      try { isCopied = document.execCommand('copy'); } catch (copyError) { isCopied = false; }
      pageSelection.removeAllRanges();
      document.body.removeChild(copyHolder);
      showCopyResult(copyButton, isCopied ? M('copied') : M('copy_failed'));
    };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(copyValue).then(onCopied, copyByCommand);
    } else {
      copyByCommand();
    }
  });

  var form = document.getElementById('report-form');

  var unsaved = false;
  var leaving = false;
  var editSeq = 0;
  function markEdited() { unsaved = true; editSeq++; }
  document.querySelectorAll('form[data-leave-warn="1"]').forEach(function (f) {
    if (f.getAttribute('data-unsaved') === '1') { unsaved = true; }
    f.addEventListener('input', markEdited);
    f.addEventListener('change', markEdited);
  });
  window.addEventListener('beforeunload', function (e) {
    if (unsaved && !leaving) {
      e.preventDefault();
      e.returnValue = '';
    }
  });

  document.querySelectorAll('.tabbed-sections').forEach(function (tabbedContainer) {
    var tabSectionList = Array.prototype.filter.call(tabbedContainer.children, function (childElement) {
      return childElement.matches && childElement.matches('section[data-tab-title]');
    });
    if (tabSectionList.length < uiSettings.tabMinSections) { return; }
    var tabBar = document.createElement('div');
    tabBar.className = 'section-tabs';
    tabBar.setAttribute('role', 'tablist');
    var showTabSection = function (shownSection) {
      tabSectionList.forEach(function (tabSection, tabIndex) {
        var isShown = tabSection === shownSection;
        tabSection.hidden = !isShown;
        tabBar.children[tabIndex].classList.toggle('active', isShown);
        tabBar.children[tabIndex].setAttribute('aria-selected', isShown ? 'true' : 'false');
      });
    };
    tabSectionList.forEach(function (tabSection) {
      var tabButton = document.createElement('button');
      tabButton.type = 'button';
      tabButton.setAttribute('role', 'tab');
      tabButton.textContent = tabSection.getAttribute('data-tab-title');
      tabButton.addEventListener('click', function () {
        showTabSection(tabSection);
        if (window.history && window.history.replaceState) { window.history.replaceState(null, '', '#' + tabSection.id); }
      });
      tabBar.appendChild(tabButton);
    });
    tabbedContainer.insertBefore(tabBar, tabSectionList[0]);
    var hashSection = window.location.hash ? document.getElementById(window.location.hash.slice(1)) : null;
    var errorSection = tabSectionList.filter(function (tabSection) { return tabSection.querySelector('.field-error, .flash-error'); })[0];
    showTabSection(tabSectionList.indexOf(hashSection) !== -1 ? hashSection : (errorSection || tabSectionList[0]));
  });

  document.querySelectorAll('input.table-filter').forEach(function (tableFilterInput) {
    var filteredTable = document.querySelector(tableFilterInput.getAttribute('data-filter-table'));
    if (!filteredTable) { return; }
    tableFilterInput.hidden = false;
    tableFilterInput.addEventListener('input', function () {
      var filterText = tableFilterInput.value.trim().toLowerCase();
      filteredTable.querySelectorAll('tbody tr').forEach(function (tableRow) {
        tableRow.hidden = filterText !== '' && tableRow.textContent.toLowerCase().indexOf(filterText) === -1;
      });
    });
  });

  var TAG_PICKER_MAX_ITEMS = uiSettings.tagPickerMaxItems;
  document.querySelectorAll('select.tag-picker').forEach(function (pickerSelect, pickerIndex) {
    var pickerRoot = document.createElement('div');
    pickerRoot.className = 'tag-picker-box';
    var chipArea = document.createElement('div');
    chipArea.className = 'tag-picker-chosen';
    var searchInput = document.createElement('input');
    searchInput.type = 'search';
    searchInput.className = 'tag-picker-search';
    searchInput.id = (pickerSelect.id || 'tag-picker-' + pickerIndex) + '-search';
    searchInput.placeholder = pickerSelect.getAttribute('data-search-placeholder') || '';
    searchInput.setAttribute('autocomplete', 'off');
    searchInput.setAttribute('role', 'combobox');
    searchInput.setAttribute('aria-expanded', 'false');
    var resultList = document.createElement('ul');
    resultList.className = 'tag-picker-list';
    resultList.id = 'tag-picker-list-' + pickerIndex;
    resultList.setAttribute('role', 'listbox');
    resultList.hidden = true;
    searchInput.setAttribute('aria-controls', resultList.id);
    pickerRoot.appendChild(chipArea);
    pickerRoot.appendChild(searchInput);
    pickerRoot.appendChild(resultList);
    pickerSelect.parentNode.insertBefore(pickerRoot, pickerSelect);
    pickerSelect.hidden = true;
    var pickerLabel = pickerSelect.id ? document.querySelector('label[for="' + pickerSelect.id + '"]') : null;
    if (pickerLabel) { pickerLabel.htmlFor = searchInput.id; }
    var activeIndex = -1;

    var closeList = function () {
      resultList.hidden = true;
      searchInput.setAttribute('aria-expanded', 'false');
      activeIndex = -1;
    };
    var renderChip = function () {
      chipArea.textContent = '';
      var chosenOption = pickerSelect.options[pickerSelect.selectedIndex];
      if (!chosenOption || chosenOption.value === '') {
        var emptyText = document.createElement('span');
        emptyText.className = 'muted';
        emptyText.textContent = chosenOption ? chosenOption.textContent : '';
        chipArea.appendChild(emptyText);
        return;
      }
      var chosenChip = document.createElement('span');
      chosenChip.className = 'tag tag-picker-chip';
      chosenChip.appendChild(document.createTextNode(chosenOption.textContent));
      var clearButton = document.createElement('button');
      clearButton.type = 'button';
      clearButton.className = 'tag-picker-clear';
      clearButton.textContent = '×';
      clearButton.setAttribute('aria-label', M('clear_selection'));
      clearButton.addEventListener('click', function () { choose(''); searchInput.focus(); });
      chosenChip.appendChild(clearButton);
      chipArea.appendChild(chosenChip);
    };
    var choose = function (optionValue) {
      pickerSelect.value = optionValue;
      pickerSelect.dispatchEvent(new Event('change', { bubbles: true }));
      searchInput.value = '';
      closeList();
      renderChip();
    };
    var itemList = function () { return Array.prototype.slice.call(resultList.querySelectorAll('li[role="option"]')); };
    var markActive = function (nextIndex) {
      var items = itemList();
      if (items.length === 0) { return; }
      activeIndex = (nextIndex + items.length) % items.length;
      items.forEach(function (item, itemIndex) {
        item.classList.toggle('active', itemIndex === activeIndex);
        item.setAttribute('aria-selected', itemIndex === activeIndex ? 'true' : 'false');
      });
      items[activeIndex].scrollIntoView({ block: 'nearest' });
    };
    var renderList = function () {
      var searchText = searchInput.value.trim().toLowerCase();
      resultList.textContent = '';
      activeIndex = -1;
      var shownCount = 0;
      var matchedCount = 0;
      var lastGroupLabel = null;
      Array.prototype.forEach.call(pickerSelect.querySelectorAll('option'), function (candidateOption) {
        if (candidateOption.value === '' || candidateOption.value === pickerSelect.value) { return; }
        if (searchText !== '' && candidateOption.textContent.toLowerCase().indexOf(searchText) === -1) { return; }
        matchedCount++;
        if (shownCount >= TAG_PICKER_MAX_ITEMS) { return; }
        var groupLabel = candidateOption.parentNode.tagName === 'OPTGROUP' ? candidateOption.parentNode.label : '';
        if (groupLabel !== '' && groupLabel !== lastGroupLabel) {
          var groupHeading = document.createElement('li');
          groupHeading.className = 'tag-picker-group';
          groupHeading.setAttribute('role', 'presentation');
          groupHeading.textContent = groupLabel;
          resultList.appendChild(groupHeading);
        }
        lastGroupLabel = groupLabel;
        var candidateItem = document.createElement('li');
        candidateItem.setAttribute('role', 'option');
        candidateItem.setAttribute('data-value', candidateOption.value);
        candidateItem.textContent = candidateOption.textContent;
        candidateItem.addEventListener('mousedown', function (mouseEvent) { mouseEvent.preventDefault(); choose(candidateOption.value); });
        resultList.appendChild(candidateItem);
        shownCount++;
      });
      if (matchedCount === 0 || matchedCount > shownCount) {
        var footNote = document.createElement('li');
        footNote.className = 'tag-picker-note';
        footNote.setAttribute('role', 'presentation');
        footNote.textContent = matchedCount === 0 ? M('no_match') : M('more_matches', { count: matchedCount - shownCount });
        resultList.appendChild(footNote);
      }
      resultList.hidden = false;
      searchInput.setAttribute('aria-expanded', 'true');
      if (searchText !== '' && shownCount > 0) { markActive(0); }
    };
    searchInput.addEventListener('input', renderList);
    searchInput.addEventListener('focus', renderList);
    searchInput.addEventListener('blur', closeList);
    searchInput.addEventListener('keydown', function (keyEvent) {
      if (keyEvent.key === 'ArrowDown' || keyEvent.key === 'ArrowUp') {
        keyEvent.preventDefault();
        if (resultList.hidden) { renderList(); }
        markActive(activeIndex + (keyEvent.key === 'ArrowDown' ? 1 : -1));
      } else if (keyEvent.key === 'Enter') {
        if (!resultList.hidden) {
          keyEvent.preventDefault();
          var activeItem = itemList()[activeIndex];
          if (activeItem) { choose(activeItem.getAttribute('data-value')); }
        }
      } else if (keyEvent.key === 'Escape') {
        closeList();
      }
    });
    renderChip();
  });

  document.addEventListener('change', function (changeEvent) {
    var templateSelect = changeEvent.target;
    if (!templateSelect.classList || !templateSelect.classList.contains('comment-template-select') || templateSelect.value === '') { return; }
    var commentTextarea = templateSelect.closest('form').querySelector('textarea[name="comment"]');
    if (!commentTextarea) { return; }
    commentTextarea.value = commentTextarea.value === '' ? templateSelect.value : commentTextarea.value + '\n' + templateSelect.value;
    commentTextarea.dispatchEvent(new Event('input', { bubbles: true }));
    templateSelect.value = '';
    commentTextarea.focus();
  });

  document.addEventListener('submit', function (e) {
    var f = e.target;
    var submitter = e.submitter;
    var msg = (submitter && submitter.getAttribute('data-confirm')) || f.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { e.preventDefault(); return; }
    f.querySelectorAll('input[type=checkbox][data-confirm-on]').forEach(function (cb) {
      if (cb.checked && !cb.defaultChecked && !window.confirm(M('confirm_on', { text: cb.getAttribute('data-confirm-on') }))) {
        e.preventDefault();
      }
    });
    if (e.defaultPrevented) { return; }
    if (f.dataset.submitting === '1') { e.preventDefault(); return; }
    leaving = true;
    f.dataset.submitting = '1';
    window.setTimeout(function () { f.dataset.submitting = '0'; }, uiSettings.submitResetMs);
  });

  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('.print-button')) { window.print(); }
  });

  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('.open-cell');
    if (!btn || !window.fetch) { return; }
    var u = new URL(window.location.href);
    u.search = '?cell=' + encodeURIComponent(btn.getAttribute('data-cell'));
    fetch(u.toString(), { credentials: uiSettings.fetchCredentials })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var span = btn.nextElementSibling;
        setMessageText(span, j.ok ? j.text : M('cannot_show'));
        btn.hidden = true;
      })
      .catch(function () { btn.textContent = M('network_error'); });
  });

  var wizardForm = document.getElementById('report-form');
  var wizardNav = wizardForm ? wizardForm.querySelector('.wizard-nav') : null;
  if (wizardForm && wizardNav) {
    var wizardModeSwitch = wizardForm.querySelector('.wizard-mode-switch');
    var wizardToggleButton = wizardForm.querySelector('.wizard-toggle');
    var wizardProgress = wizardNav.querySelector('.wizard-progress');
    var wizardMessage = wizardNav.querySelector('.wizard-message');
    var wizardPrevButton = wizardNav.querySelector('.wizard-prev');
    var wizardNextButton = wizardNav.querySelector('.wizard-next');
    var narrowScreenQuery = window.matchMedia('(max-width: 720px)');
    var wizardStepIndex = 0;
    var isReviewStep = false;
    var readWizardMode = function () {
      try { return localStorage.getItem('reportEditMode') || 'step'; } catch (storageError) { return 'step'; }
    };
    var writeWizardMode = function (modeName) {
      try { localStorage.setItem('reportEditMode', modeName); } catch (storageError) {  }
    };
    var wizardSteps = function () {
      var stepList = [];
      Array.prototype.forEach.call(wizardForm.querySelectorAll('fieldset.block'), function (blockFieldset) {
        var headerElements = Array.prototype.filter.call(blockFieldset.children, function (childElement) {
          return childElement.tagName !== 'LEGEND' && !childElement.classList.contains('field');
        });
        var visibleFields = Array.prototype.filter.call(blockFieldset.querySelectorAll('.field'), function (fieldElement) { return !fieldElement.hidden; });
        if (!visibleFields.length) {
          if (headerElements.length) { stepList.push({block: blockFieldset, elements: headerElements, isHeader: true}); }
          return;
        }
        visibleFields.forEach(function (fieldElement, fieldIndex) {
          stepList.push({block: blockFieldset, elements: fieldIndex === 0 ? headerElements.concat([fieldElement]) : [fieldElement], isHeader: false});
        });
      });
      return stepList;
    };
    var clearWizardMarks = function () {
      Array.prototype.forEach.call(wizardForm.querySelectorAll('.wizard-current, .wizard-current-block'), function (markedElement) {
        markedElement.classList.remove('wizard-current', 'wizard-current-block');
      });
    };
    var showWizardStep = function () {
      var stepList = wizardSteps();
      clearWizardMarks();
      wizardMessage.hidden = true;
      if (isReviewStep || !stepList.length) {
        wizardForm.classList.remove('wizard-active');
        wizardForm.classList.add('wizard-review');
        setMessageText(wizardProgress, M('wizard_review'));
        wizardPrevButton.hidden = false;
        wizardNextButton.hidden = true;
        return;
      }
      wizardForm.classList.remove('wizard-review');
      wizardForm.classList.add('wizard-active');
      wizardStepIndex = Math.max(0, Math.min(wizardStepIndex, stepList.length - 1));
      var currentStep = stepList[wizardStepIndex];
      currentStep.block.classList.add('wizard-current-block');
      currentStep.elements.forEach(function (stepElement) { stepElement.classList.add('wizard-current'); });
      setMessageText(wizardProgress, M('wizard_progress', {current: wizardStepIndex + 1, total: stepList.length}));
      wizardPrevButton.hidden = wizardStepIndex === 0;
      wizardNextButton.hidden = false;
      setMessageText(wizardNextButton, wizardStepIndex === stepList.length - 1 ? M('wizard_check') : M('wizard_next'));
      var focusTarget = currentStep.elements[0].querySelector('input:not([type=hidden]), select, textarea');
      if (focusTarget && document.activeElement !== focusTarget) { try { focusTarget.focus({preventScroll: true}); } catch (focusError) { focusTarget.focus(); } }
      wizardForm.scrollIntoView({block: 'start'});
    };
    var applyWizardMode = function () {
      var isStepMode = narrowScreenQuery.matches && readWizardMode() === 'step' && !wizardForm.querySelector('.field .field-error');
      wizardNav.hidden = !isStepMode;
      wizardModeSwitch.hidden = !narrowScreenQuery.matches;
      setMessageText(wizardToggleButton, isStepMode ? M('wizard_list') : M('wizard_step'));
      if (isStepMode) {
        showWizardStep();
      } else {
        clearWizardMarks();
        wizardForm.classList.remove('wizard-active', 'wizard-review');
      }
    };
    wizardNextButton.addEventListener('click', function () {
      var stepList = wizardSteps();
      if (wizardStepIndex >= stepList.length - 1) {
        isReviewStep = true;
      } else {
        wizardStepIndex++;
      }
      showWizardStep();
    });
    wizardPrevButton.addEventListener('click', function () {
      if (isReviewStep) {
        isReviewStep = false;
        wizardStepIndex = wizardSteps().length - 1;
      } else {
        wizardStepIndex = Math.max(0, wizardStepIndex - 1);
      }
      showWizardStep();
    });
    wizardToggleButton.addEventListener('click', function () {
      writeWizardMode(wizardNav.hidden ? 'step' : 'list');
      isReviewStep = false;
      applyWizardMode();
    });
    if (narrowScreenQuery.addEventListener) {
      narrowScreenQuery.addEventListener('change', applyWizardMode);
    }
    applyWizardMode();
  }

  if (form && form.getAttribute('data-autosave') === '1' && window.fetch && window.FormData) {
    var dirty = false;
    var stopped = false;
    var status = form.querySelector('.autosave-status');
    form.addEventListener('input', function () { dirty = true; });
    form.addEventListener('change', function () { dirty = true; });
    form.addEventListener('submit', function () { dirty = false; });
    var showAutosaveStatus = function (statusText) { if (status) { setMessageText(status, statusText); } };
    window.setInterval(function () {
      if (!dirty || stopped) { return; }
      sendAutosave();
    }, uiSettings.autosaveIntervalMs);
    var sendAutosave = function () {
      if (!dirty || stopped || form.dataset.submitting === '1') { return; }
      dirty = false;
      var seq = editSeq;
      var data = new FormData(form);
      data.set('action', uiSettings.actionAutosave);
      data.set('request_key', randomHex(uiSettings.requestKeyBytes));
      var ctrl = window.AbortController ? new AbortController() : null;
      var timer = window.setTimeout(function () { if (ctrl) { ctrl.abort(); } }, uiSettings.fetchTimeoutMs);
      fetch(form.getAttribute('action'), { method: uiSettings.fetchMethodPost, body: data, credentials: uiSettings.fetchCredentials, headers: { Accept: uiSettings.fetchAcceptJson }, signal: ctrl ? ctrl.signal : undefined })
        .then(function (response) {
          return response.json().catch(function () { return { ok: false, reason: uiSettings.reasonError }; });
        })
        .then(function (j) {
          if (j.reason === uiSettings.reasonLogin || (j.reason === uiSettings.reasonError && j.status === uiSettings.httpForbidden)) {
            dirty = true;
            if (j.reason === uiSettings.reasonLogin) { showAutosaveStatus(M('autosave_login')); }
            return;
          }
          if (j.reason === uiSettings.reasonNotDraft) {
            stopped = true;
            showAutosaveStatus(M('autosave_submitted'));
            return;
          }
          if (j.reason === uiSettings.reasonError) {
            dirty = true;
            showAutosaveStatus(M('autosave_error'));
            return;
          }
          if (j.reason === uiSettings.reasonConflict) {
            if (status) { setMessageText(status, M('autosave_conflict')); }
            stopped = true;
            return;
          }
          var resultText = j.ok ? M('autosaved', { time: j.saved_at }) : M('autosave_invalid');
          showAutosaveStatus(resultText);
          if (!j.ok) { dirty = true; }
          if (j.ok && seq === editSeq) { unsaved = false; }
        })
        .catch(function () {
          dirty = true;
          if (status) { setMessageText(status, M('autosave_offline')); }
        })
        .then(function () { window.clearTimeout(timer); });
    };
  }

})();
