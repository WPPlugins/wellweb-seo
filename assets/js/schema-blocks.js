/**
 * Schema blocks — the @graph as a list, not a wall of JSON.
 *
 * Reads the hidden field the metabox already saves (#wellweb-chatgpt-schema-field),
 * renders each node as a collapsible, removable block, suggests blocks the page
 * is missing, and keeps the raw JSON behind a toggle. Every change writes back
 * to the hidden field only — nothing persists until the post is saved, so a
 * removal is as undoable as not pressing Update.
 *
 * Suggestions come from what the page already has and what its type usually
 * carries (docs/plans/the-redesign.md §10):
 *   - Organization present, no Person  → suggest a Person
 *   - Product present, no Review       → suggest a Review
 *   - headings that ask questions, no FAQPage → suggest an FAQPage
 * A suggested block is added as an empty skeleton. An add-on may register a
 * filler — window.wellwebSchemaBlockFiller = { label, busy, className, fill }
 * where fill(type, postId) returns a Promise of a node or null — and then the
 * button drafts the block instead (see includes/hooks.php).
 */
(function () {
  'use strict';

  var cfg = window.wellwebSchemaBlocks;
  var container = document.getElementById('wellweb-schema-blocks');
  var field = document.getElementById('wellweb-chatgpt-schema-field');
  if (!cfg || !container || !field) {
    return;
  }
  var i18n = cfg.i18n || {};
  var lastRendered = null;
  // A hidden input's defaultValue follows its value, so keep the saved one.
  var savedValue = field.value;

  // ── Parsing ────────────────────────────────────────────────────────────

  function parseSchema(raw) {
    raw = (raw || '').trim();
    if (raw === '') {
      return { nodes: [], shape: 'empty' };
    }
    // Tolerate a <script type="application/ld+json"> wrapper from paste.
    raw = raw.replace(/^<script[^>]*>/i, '').replace(/<\/script>\s*$/i, '').trim();
    var data;
    try {
      data = JSON.parse(raw);
    } catch (e) {
      // The renderer reads more than JSON.parse does (fences, several
      // <script> blocks, comments, trailing commas). The metabox passes what
      // it read, but only for the value that was saved — an edit made here
      // since then has to be real JSON.
      var normalized = field.getAttribute('data-normalized');
      if (!normalized || field.value !== savedValue) {
        return { nodes: null, shape: 'invalid' };
      }
      try {
        data = JSON.parse(normalized);
      } catch (e2) {
        return { nodes: null, shape: 'invalid' };
      }
    }
    if (Array.isArray(data)) {
      return { nodes: data, shape: 'array', context: null };
    }
    if (data && Array.isArray(data['@graph'])) {
      return { nodes: data['@graph'], shape: 'graph', context: data['@context'] || 'https://schema.org', root: data };
    }
    if (data && typeof data === 'object') {
      return { nodes: [data], shape: 'single', context: data['@context'] || null };
    }
    return { nodes: null, shape: 'invalid' };
  }

  function serialize(parsed) {
    if (parsed.shape === 'graph') {
      var root = {};
      for (var k in parsed.root) {
        if (Object.prototype.hasOwnProperty.call(parsed.root, k)) {
          root[k] = parsed.root[k];
        }
      }
      root['@graph'] = parsed.nodes;
      return JSON.stringify(root, null, 2);
    }
    if (parsed.shape === 'array') {
      return JSON.stringify(parsed.nodes, null, 2);
    }
    if (parsed.nodes.length === 0) {
      return '';
    }
    if (parsed.nodes.length === 1 && (parsed.shape === 'single' || parsed.shape === 'empty')) {
      return JSON.stringify(parsed.nodes[0], null, 2);
    }
    // Grew past one node: promote to a graph.
    return JSON.stringify({ '@context': 'https://schema.org', '@graph': parsed.nodes }, null, 2);
  }

  function nodeType(node) {
    var t = node && node['@type'];
    if (Array.isArray(t)) { t = t.join(', '); }
    return t || '?';
  }

  function nodeName(node) {
    return (node && (node.name || node.headline || node.url || '')) + '';
  }

  function graphHasType(nodes, type) {
    return nodes.some(function (n) {
      var t = n && n['@type'];
      return Array.isArray(t) ? t.indexOf(type) !== -1 : t === type;
    });
  }

  // ── Suggestions ────────────────────────────────────────────────────────

  function pageAsksQuestions() {
    // Gutenberg renders headings into the editor DOM; the classic editor keeps
    // them inside TinyMCE's iframe. Either way this is a heuristic, and a miss
    // just means no suggestion.
    var headings = document.querySelectorAll('.editor-styles-wrapper h2, .editor-styles-wrapper h3');
    var count = 0;
    headings.forEach(function (h) {
      if (/\?\s*$/.test(h.textContent || '')) { count++; }
    });
    if (count === 0 && window.tinymce && window.tinymce.activeEditor && window.tinymce.activeEditor.getBody) {
      try {
        var body = window.tinymce.activeEditor.getBody();
        body.querySelectorAll('h2, h3').forEach(function (h) {
          if (/\?\s*$/.test(h.textContent || '')) { count++; }
        });
      } catch (e) { /* no editor, no suggestion */ }
    }
    return count >= 2;
  }

  function suggestions(nodes) {
    var out = [];
    if (graphHasType(nodes, 'Organization') && !graphHasType(nodes, 'Person')) {
      out.push({ type: 'Person', why: i18n.suggestPerson });
    }
    if (graphHasType(nodes, 'Product') && !graphHasType(nodes, 'Review')) {
      out.push({ type: 'Review', why: i18n.suggestReview });
    }
    if (nodes.length > 0 && !graphHasType(nodes, 'FAQPage') && pageAsksQuestions()) {
      out.push({ type: 'FAQPage', why: i18n.suggestFaq });
    }
    return out;
  }

  // ── Rendering ──────────────────────────────────────────────────────────

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) { node.className = className; }
    if (text) { node.textContent = text; }
    return node;
  }

  function render() {
    var raw = field.value;
    lastRendered = raw;
    container.textContent = '';

    var parsed = parseSchema(raw);

    if (parsed.shape === 'invalid') {
      var bad = el('p', 'wpds-muted', i18n.invalid);
      container.appendChild(bad);
      container.appendChild(rawToggle());
      return;
    }

    var list = el('div', 'wellweb-schema-blocklist');

    if (parsed.nodes.length === 0) {
      list.appendChild(el('p', 'wpds-muted', i18n.empty));
    }

    parsed.nodes.forEach(function (node, index) {
      var block = el('details', 'wpds-schema-block');
      var head = el('summary', 'wpds-schema-block__head');
      head.appendChild(el('span', 'wpds-badge wpds-badge--blue', nodeType(node)));
      var name = nodeName(node);
      if (name) {
        head.appendChild(el('span', 'wpds-schema-block__name', name.length > 60 ? name.slice(0, 57) + '…' : name));
      }
      var remove = el('button', 'wpds-btn wpds-btn--ghost wpds-btn--sm wpds-schema-block__remove', i18n.remove);
      remove.type = 'button';
      remove.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        parsed.nodes.splice(index, 1);
        field.value = serialize(parsed);
        render();
        var note = el('p', 'wpds-muted', i18n.removed);
        container.insertBefore(note, container.firstChild);
      });
      head.appendChild(remove);
      block.appendChild(head);

      var body = el('pre', 'wpds-schema-block__json');
      body.textContent = JSON.stringify(node, null, 2);
      block.appendChild(body);
      list.appendChild(block);
    });

    container.appendChild(list);

    // ── Suggestions row ──────────────────────────────────────────────────
    var suggest = suggestions(parsed.nodes || []);
    if (suggest.length) {
      var wrap = el('div', 'wellweb-schema-suggest');
      wrap.appendChild(el('div', 'wpds-muted wellweb-schema-suggest__label', i18n.suggested));
      suggest.forEach(function (sugg) {
        var row = el('div', 'wellweb-schema-suggest__row');
        row.appendChild(el('span', 'wpds-badge wpds-badge--ghost', sugg.type));
        row.appendChild(el('span', 'wpds-muted', sugg.why));
        var f = filler();
        var btn = el('button', 'wpds-btn wpds-btn--sm ' + ( f && f.className ? f.className : 'wpds-btn--secondary' ),
          f && f.label ? f.label : i18n.addEmpty);
        btn.type = 'button';
        btn.addEventListener('click', function () {
          addBlock(sugg.type, btn, parsed);
        });
        row.appendChild(btn);
        wrap.appendChild(row);
      });
      container.appendChild(wrap);
    }

    container.appendChild(rawToggle());
  }

  function rawToggle() {
    var wrap = el('div', 'wellweb-schema-raw');
    var btn = el('button', 'wpds-btn wpds-btn--ghost wpds-btn--sm', i18n.rawToggle);
    btn.type = 'button';
    var area = document.createElement('textarea');
    area.className = 'wpds-textarea wpds-textarea--mono wellweb-schema-raw__area';
    area.rows = 12;
    area.hidden = true;
    btn.addEventListener('click', function () {
      if (area.hidden) {
        area.value = field.value;
        area.hidden = false;
        btn.textContent = i18n.rawClose;
      } else {
        area.hidden = true;
        btn.textContent = i18n.rawToggle;
      }
    });
    area.addEventListener('change', function () {
      field.value = area.value;
      render();
    });
    wrap.appendChild(btn);
    wrap.appendChild(area);
    return wrap;
  }

  function skeleton(type) {
    switch (type) {
      case 'Person':
        return { '@type': 'Person', name: '', jobTitle: '', url: '' };
      case 'Review':
        return { '@type': 'Review', reviewBody: '', author: { '@type': 'Person', name: '' }, reviewRating: { '@type': 'Rating', ratingValue: '' } };
      case 'FAQPage':
        return { '@type': 'FAQPage', mainEntity: [ { '@type': 'Question', name: '', acceptedAnswer: { '@type': 'Answer', text: '' } } ] };
      default:
        return { '@type': type, name: '' };
    }
  }

  function insertNode(parsed, node) {
    if (parsed.shape === 'empty' || parsed.nodes === null) {
      parsed = { nodes: [], shape: 'empty' };
    }
    parsed.nodes.push(node);
    field.value = serialize(parsed);
    render();
  }

  function filler() {
    var f = window.wellwebSchemaBlockFiller;
    return ( f && typeof f.fill === 'function' ) ? f : null;
  }

  function addBlock(type, btn, parsed) {
    var f = filler();
    if (!f) {
      insertNode(parsed, skeleton(type));
      return;
    }
    btn.disabled = true;
    if (f.busy) { btn.textContent = f.busy; }

    var failed = function () {
      insertNode(parsed, skeleton(type));
      container.insertBefore(el('p', 'wpds-muted', i18n.addFailed), container.firstChild);
    };
    Promise.resolve()
      .then(function () { return f.fill(type, container.getAttribute('data-post-id') || '0'); })
      .then(function (node) {
        if (node && typeof node === 'object') {
          insertNode(parsed, node);
        } else {
          failed();
        }
      })
      .catch(failed);
  }

  // ── Wiring ─────────────────────────────────────────────────────────────

  // First render after every footer script has run, so a filler registered
  // by a script printed after this one is already in place.
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', render);
  } else {
    render();
  }

  // The generator (metabox-schema-editor.js) writes the hidden field directly; a
  // value property change fires no event, so re-render whenever the schema
  // details is opened and cheaply poll while it is.
  var fold = container.closest('details');
  if (fold) {
    fold.addEventListener('toggle', function () {
      if (fold.open && field.value !== lastRendered) { render(); }
    });
  }
  setInterval(function () {
    if ((!fold || fold.open) && field.value !== lastRendered) { render(); }
  }, 2000);

  // The preview column defaults closed on a narrow editor (plan §9): open on a
  // wide screen where it costs nothing, folded where it crowds the fields.
  var preview = document.getElementById('wellweb-preview-fold');
  var box = document.getElementById('wellweb-seoheader');
  if (preview && box && box.offsetWidth > 0 && box.offsetWidth < 900) {
    preview.removeAttribute('open');
  }
})();
