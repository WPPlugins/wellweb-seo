// Icons come from wellweb_seo_icon() via wellwebAjax.icons — one source for
// the paths, so this cannot drift back to an icon font.
function WWICO( name ) {
  return ( window.wellwebAjax && wellwebAjax.icons && wellwebAjax.icons[ name ] ) || '';
}
jQuery(document).ready(function($) {
    // The schema editor: the modal, validation, and the hidden field the post
    // saves. Anything that produces schema text (a paste, or an add-on's
    // generator) hands it over through window.wellwebSchemaEditor below.

    // Put schema text into the editor: strip code fences, keep it in the
    // modal, and save it into the hidden field when it validates.
    function applySchemaText(content) {
        content = String(content || '').trim();
        content = content.replace(/^```(?:json|html)?\s*/i, '');
        content = content.replace(/\s*```$/, '');
        content = content.trim();

        $('#wellweb-chatgpt-modal-editor').val(content);
        autoSaveGeneratedSchema(content);
        $('#wellweb-chatgpt-result').show();
    }

    // Modal functionality (.wpds-modal)
    function openModal() {
        const $modal = $('#wellweb-chatgpt-modal');
        // The modal markup lives inside the editor metabox, which is trapped in
        // the block editor's stacking context — the fixed sidebar overlapped it
        // and hid the Cancel/Update buttons. Reparent to <body> so its z-index
        // is evaluated against the document root, above the editor chrome.
        if (!$modal.parent().is('body')) {
            $modal.appendTo('body');
        }
        $modal.prop('hidden', false);
        $('body').addClass('wpds-modal-open');
    }

    function closeModal() {
        $('#wellweb-chatgpt-modal').prop('hidden', true);
        $('body').removeClass('wpds-modal-open');
    }

    // Edit button on the active-schema indicator — load whatever is currently
    // stored into the modal, then open it. Works both for a freshly generated
    // schema and for one already saved on the post.
    // Both the in-result "Edit Schema" button and the always-visible
    // "Add Manually / Edit / Paste" button next to Generate open the editor.
    // The manual button works even when no schema exists yet, so the modal
    // starts empty and the user can paste JSON-LD by hand.
    $(document).on('click', '#wellweb-chatgpt-edit, #wellweb-chatgpt-edit-manual', function() {
        const existingSchema = $('#wellweb-chatgpt-schema-field').val();
        $('#wellweb-chatgpt-modal-editor').val(existingSchema || '');
        openModal();
    });

    // Close on backdrop, close button, or Cancel — anything carrying [data-close],
    // plus the explicit Cancel button id.
    $(document).on('click', '#wellweb-chatgpt-modal [data-close], #wellweb-chatgpt-modal-cancel', function() {
        closeModal();
    });

    // Close on Escape key while the modal is visible.
    $(document).on('keydown', function(e) {
        if (e.key === 'Escape' && !$('#wellweb-chatgpt-modal').prop('hidden')) {
            closeModal();
        }
    });

    // Helper function to validate raw JSON schema (without script tags)
    function validateRawJsonSchema(content) {
        const result = { ok: false, error: '', cleanedContent: content };

        // Clean up the content
        let cleaned = content.trim();
        cleaned = cleaned.replace(/^```(?:json|html)?\s*/i, '');
        cleaned = cleaned.replace(/\s*```$/, '');
        cleaned = cleaned.trim();

        // Remove script tags if present
        if (cleaned.includes('<script')) {
            const match = cleaned.match(/<script[^>]*>([\s\S]*?)<\/script>/i);
            if (match) {
                cleaned = match[1].trim();
            }
        }

        // Try to fix common JSON issues with unescaped quotes in strings
        cleaned = fixUnescapedQuotesInJson(cleaned);

        result.cleanedContent = cleaned;

        // Validate JSON
        try {
            const parsed = JSON.parse(cleaned);
            if (typeof parsed === 'object' && parsed !== null) {
                result.ok = true;
            } else {
                result.error = 'Schema must be a JSON object';
            }
        } catch (e) {
            result.error = 'Invalid JSON: ' + e.message;
        }

        return result;
    }

    // Helper function to fix unescaped quotes inside JSON string values
    function fixUnescapedQuotesInJson(jsonStr) {
        // First, try to parse - if it works, no fix needed
        try {
            JSON.parse(jsonStr);
            return jsonStr;
        } catch (e) {
            // JSON is invalid, try simple fix: replace unescaped quotes in values with single quotes
        }

        // Simple approach: find string values and replace internal " with '
        // Match patterns like "key": "value with "quotes" inside"
        let fixed = jsonStr.replace(/"([^"]*)"(\s*[,}\]\n\r])/g, function(match, content, ending) {
            // Replace any unescaped quotes inside the content with single quotes
            const cleanContent = content.replace(/"/g, "'");
            return '"' + cleanContent + '"' + ending;
        });

        // Verify the fix worked
        try {
            JSON.parse(fixed);
            return fixed;
        } catch (e) {
            // Fix didn't work, return original
            return jsonStr;
        }
    }

    // Auto-save generated schema function
    function autoSaveGeneratedSchema(content) {
        if (!content) return;

        // Validate the schema before auto-saving
        const validationResult = validateRawJsonSchema(content);

        if (validationResult.ok) {
            // Auto-save to hidden field (use cleaned content)
            $('#wellweb-chatgpt-schema-field').val(validationResult.cleanedContent);

            // Update visual indicators
            updateSchemaStatus(true);

            // Show success message
            showSuccessMessage('Schema added and will be saved when you update the post!');
        } else {
            // If validation fails, still show the result but don't auto-save
            console.warn('Schema has validation errors, not saving it yet:', validationResult.error);
            showSuccessMessage('Schema added, but it does not validate yet. Review and edit it in the modal before saving.');
        }
    }

    // Handle save to page (now just updates the auto-saved schema)
    $('#wellweb-chatgpt-modal-save').on('click', function() {
        const schemaContent = $('#wellweb-chatgpt-modal-editor').val().trim();

        if (!schemaContent) {
            alert('Please enter some schema content before saving.');
            return;
        }

        // Validate the schema before saving
        const validationResult = validateRawJsonSchema(schemaContent);

        if (!validationResult.ok) {
            alert('Schema validation failed:\n\n' + validationResult.error + '\n\nPlease fix the issues and try again.');
            return;
        }

        // Update schema in hidden field with cleaned content
        $('#wellweb-chatgpt-schema-field').val(validationResult.cleanedContent);

        // Update modal editor with cleaned content too
        $('#wellweb-chatgpt-modal-editor').val(validationResult.cleanedContent);

        // Update visual indicators
        updateSchemaStatus(true);

        // Close modal
        closeModal();

        // Show success message
        showSuccessMessage('Schema updated and will be saved when you update the post!');
    });


    // Single canonical "schema active" indicator: the token-styled
    // #wellweb-chatgpt-result block. This previously ALSO injected a second
    // hard-coded-colour #wellweb-chatgpt-current block saying nearly the same
    // thing, so generating a schema showed two stacked "Edit Schema" boxes.
    function updateSchemaStatus(hasSchema) {
        if (hasSchema) {
            $('#wellweb-chatgpt-result').show();
        } else {
            $('#wellweb-chatgpt-result').hide();
        }
    }

    // Function to show success message
    function showSuccessMessage(message) {
        const $successDiv = $('<div id="wellweb-chatgpt-success" style="background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 10px; border-radius: 4px; margin-top: 10px;"><p>' + WWICO('check') + ' ' + message + '</p></div>');
        
        $('#wellweb-chatgpt-result').after($successDiv);
        
        setTimeout(function() {
            $successDiv.fadeOut(function() {
                $(this).remove();
            });
        }, 5000);
    }

    // JSON-LD Validator Functions
    /** Extract JSON string from a <script type="application/ld+json">…</script> blob */
    function extractJsonFromScriptTag(aiOutput) {
        if (typeof aiOutput !== 'string') return { jsonStr: null, error: 'Schema input is not a string' };
        const m = aiOutput.match(/<script[^>]*type=["']application\/ld\+json["'][^>]*>([\s\S]*?)<\/script>/i);
        if (!m) return { jsonStr: null, error: 'No <script type="application/ld+json"> found' };
        let jsonStr = m[1].trim();

        // De-HTML-entity for common cases (defensive; input is usually plain JSON)
        jsonStr = jsonStr
            .replace(/&quot;/g, '"')
            .replace(/&#39;/g, "'")
            .replace(/&amp;/g, '&')
            .replace(/&#xA;/gi, '\n')
            .replace(/&#10;/g, '\n')
            .replace(/\uFEFF/g, ''); // remove BOM if any

        return { jsonStr, error: null };
    }

    /** Basic type helpers */
    const isObj = (x) => x && typeof x === 'object' && !Array.isArray(x);
    const asArray = (x) => Array.isArray(x) ? x : (x == null ? [] : [x]);
    const hasType = (node, type) => {
        const t = node && node['@type'];
        if (!t) return false;
        if (Array.isArray(t)) return t.includes(type);
        return t === type;
    };

    /** Validate FAQPage shape */
    function validateFAQPage(node, out) {
        if (!hasType(node, 'FAQPage')) return false;
        if (!Array.isArray(node.mainEntity) || node.mainEntity.length === 0) {
            out.errors.push('FAQPage.mainEntity must be a non-empty array of Questions');
            return true;
        }
        node.mainEntity.forEach((q, i) => {
            if (!hasType(q, 'Question')) out.errors.push(`FAQPage.mainEntity[${i}] must have "@type":"Question"`);
            if (!q.name || typeof q.name !== 'string') out.errors.push(`Question[${i}].name is required`);
            const ans = q.acceptedAnswer;
            if (!isObj(ans) || !hasType(ans, 'Answer')) out.errors.push(`Question[${i}].acceptedAnswer must be an Answer`);
            if (ans && !ans.text) out.errors.push(`Answer for Question[${i}] must have "text"`);
        });
        return true;
    }

    /** Validate Review(+AggregateRating) bearing entity: Product/Service/LocalBusiness */
    function validateReviewCarrier(node, out) {
        const allowed = ['Product', 'Service', 'LocalBusiness', 'SoftwareApplication', 'Recipe', 'Course'];
        const okType = allowed.some(t => hasType(node, t));
        if (!okType) return false;

        // Reviews (optional, but if present, check minimal shape)
        const reviews = asArray(node.review);
        reviews.forEach((r, i) => {
            if (!isObj(r) || !hasType(r, 'Review')) out.errors.push(`review[${i}] must be a Review`);
            const rating = r?.reviewRating;
            if (!isObj(rating) || !hasType(rating, 'Rating')) out.errors.push(`review[${i}].reviewRating must be a Rating`);
            const rv = rating?.ratingValue;
            if (rv == null) out.errors.push(`review[${i}].reviewRating.ratingValue is required (1–5)`);
            const num = Number(rv);
            if (!(num >= 1 && num <= 5)) out.warnings.push(`review[${i}].ratingValue is not in 1–5 range`);
            const authorName = r?.author?.name || r?.author;
            if (!authorName) out.warnings.push(`review[${i}].author name missing`);
            if (!r.reviewBody) out.warnings.push(`review[${i}].reviewBody missing`);
            // datePublished is recommended
            if (!r.datePublished) out.warnings.push(`review[${i}].datePublished missing`);
        });

        // AggregateRating (optional)
        if (node.aggregateRating) {
            const ar = node.aggregateRating;
            if (!isObj(ar) || !hasType(ar, 'AggregateRating')) out.errors.push('aggregateRating must be an AggregateRating');
            const val = Number(ar?.ratingValue);
            const cnt = Number(ar?.reviewCount);
            if (Number.isNaN(val)) out.errors.push('aggregateRating.ratingValue must be a number');
            if (Number.isNaN(cnt)) out.errors.push('aggregateRating.reviewCount must be a number');
        } else if (reviews.length > 0) {
            out.warnings.push('aggregateRating is recommended when individual reviews exist');
        }

        return true;
    }

    /** Walk a JSON-LD document (object or { @graph }) and validate known shapes */
    function validateSchemaOrgShape(doc) {
        const out = { errors: [], warnings: [] };

        if (!isObj(doc)) {
            out.errors.push('Top-level JSON-LD must be an object');
            return out;
        }
        if (doc['@context'] !== 'https://schema.org') {
            out.warnings.push('Missing or different "@context"; expected "https://schema.org"');
        }

        const nodes = Array.isArray(doc['@graph']) ? doc['@graph'] : [doc];

        let seenAny = false;
        nodes.forEach((node, idx) => {
            if (!isObj(node)) return;

            const handledFAQ = validateFAQPage(node, out);
            const handledReviewCarrier = validateReviewCarrier(node, out);
            if (handledFAQ || handledReviewCarrier) seenAny = true;

            // Optional: light lint
            const t = node['@type'];
            if (!t) out.warnings.push(`Node[${idx}] has no "@type"`);
        });

        if (!seenAny) {
            out.warnings.push('No FAQPage or Product/Service/LocalBusiness entity detected (nothing to validate)');
        }

        return out;
    }

    /** Inject JSON-LD into <head>, optionally replacing previous by id */
    function injectJsonLd(jsonStrOrObj, { id = 'ai-jsonld' } = {}) {
        const head = document.head || document.getElementsByTagName('head')[0];
        if (!head) throw new Error('No <head> found');

        // Remove existing with same id
        const existing = document.getElementById(id);
        if (existing) existing.remove();

        const script = document.createElement('script');
        script.type = 'application/ld+json';
        script.id = id;
        script.text = typeof jsonStrOrObj === 'string' ? jsonStrOrObj : JSON.stringify(jsonStrOrObj);
        head.appendChild(script);
    }

    /** Main helper: parse -> validate -> inject (if ok) */
    function validateAndInjectJsonLd(aiOutput, { id = 'ai-jsonld', pageLang, validateOnly = false } = {}) {
        const result = { ok: false, errors: [], warnings: [], injected: false };

        const { jsonStr, error } = extractJsonFromScriptTag(aiOutput);
        if (error) {
            result.errors.push(error);
            return result;
        }

        let doc;
        try {
            doc = JSON.parse(jsonStr);
        } catch (e) {
            result.errors.push('JSON.parse failed: ' + (e && e.message));
            return result;
        }

        // Optional: enforce single object (not array at top)
        if (Array.isArray(doc)) {
            result.errors.push('Top-level JSON-LD must be an object, not an array');
            return result;
        }

         // Optional: add inLanguage only to CreativeWork types (NOT Service, Product, etc.)
         if (pageLang) {
             const nodes = Array.isArray(doc['@graph']) ? doc['@graph'] : [doc];
             nodes.forEach((node) => {
                 if (isObj(node) && (hasType(node, 'FAQPage') || hasType(node, 'WebPage') || hasType(node, 'Article') || hasType(node, 'BlogPosting'))) {
                     if (!node.inLanguage) node.inLanguage = pageLang;
                 }
             });
         }

        const { errors, warnings } = validateSchemaOrgShape(doc);
        result.errors.push(...errors);
        result.warnings.push(...warnings);

        if (result.errors.length === 0 && !validateOnly) {
            // Inject
            injectJsonLd(doc, { id });
            result.ok = true;
            result.injected = true;
        } else if (result.errors.length === 0) {
            result.ok = true; // Valid but not injected (validateOnly mode)
        }

        return result;
    }

    // Hook into WordPress post save process to ensure schema is saved
    function hookIntoPostSave() {
        // Hook into Gutenberg editor save
        if (typeof wp !== 'undefined' && wp.data && wp.data.subscribe) {
            let isSaving = false;
            
            wp.data.subscribe(() => {
                const editor = wp.data.select('core/editor');
                if (!editor) return;
                
                const isCurrentlySaving = editor.isSavingPost();
                const isAutosaving = editor.isAutosavingPost();
                
                // Detect when save starts (not autosave)
                if (isCurrentlySaving && !isAutosaving && !isSaving) {
                    isSaving = true;
                    ensureSchemaIsSaved();
                }
                
                // Reset flag when save completes
                if (!isCurrentlySaving && isSaving) {
                    isSaving = false;
                }
            });
        }
        
        // Hook into classic editor save
        $(document).on('submit', '#post', function() {
            ensureSchemaIsSaved();
        });
        
        // Hook into publish/update button clicks as backup
        $(document).on('click', '#publish, #save-post', function() {
            setTimeout(ensureSchemaIsSaved, 100); // Small delay to ensure form is ready
        });
    }
    
    // Ensure schema is saved when post is being saved
    function ensureSchemaIsSaved() {
        const currentSchema = $('#wellweb-chatgpt-schema-field').val();
        const modalSchema = $('#wellweb-chatgpt-modal-editor').val().trim();
        
        // If there's schema in the modal that's different from what's saved, update it
        if (modalSchema && modalSchema !== currentSchema) {
            // Quick validation
            const validationResult = validateAndInjectJsonLd(modalSchema, { 
                id: 'wellweb-chatgpt-preview',
                pageLang: (window.wellwebAjax && wellwebAjax.pageLang) || document.documentElement.lang || 'en',
                validateOnly: true
            });
            
            if (validationResult.ok) {
                $('#wellweb-chatgpt-schema-field').val(modalSchema);
            }
        }
    }

    // The editor's public surface, for anything that produces schema text.
    window.wellwebSchemaEditor = {
        apply: applySchemaText,
        validate: validateRawJsonSchema,
        setStatus: updateSchemaStatus,
        notify: showSuccessMessage,
        openModal: openModal
    };

    hookIntoPostSave();
});
