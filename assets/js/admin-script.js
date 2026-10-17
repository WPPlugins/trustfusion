document.addEventListener('DOMContentLoaded', function () {

    /* ── Copy shortcode to clipboard (My Businesses overview page) ── */
    document.querySelectorAll('.tf-copy-sc').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const el = document.getElementById(btn.dataset.target);
            if (!el) return;
            el.select();
            document.execCommand('copy');
            const orig = btn.textContent;
            btn.textContent = (typeof trustfusionAdmin !== 'undefined' && trustfusionAdmin.i18n) ? trustfusionAdmin.i18n.copied : 'Copied!';
            setTimeout(function () { btn.textContent = orig; }, 1500);
        });
    });

    /* ── Shortcode builder (Overview): rebuild the shortcode when layout / count change ── */
    document.querySelectorAll('.tf-sc-builder').forEach(function (box) {
        const layout = box.querySelector('.tf-sc-layout');
        const limit  = box.querySelector('.tf-sc-limit');
        const out    = document.getElementById(box.dataset.input);
        const desc   = box.querySelector('.tf-sc-desc');
        function update() {
            const n = Math.max(1, Math.min(500, parseInt(limit.value, 10) || 10));
            // Only write show_* attributes that differ from the Settings default.
            let extra = '';
            box.querySelectorAll('.tf-sc-show').forEach(function (cb) {
                if ((cb.checked ? '1' : '0') !== cb.dataset.default) {
                    extra += ' show_' + cb.dataset.key + '="' + (cb.checked ? 'yes' : 'no') + '"';
                }
            });
            out.value = '[trustfusion_reviews ' + box.dataset.targetAttr + ' layout="' + layout.value + '" limit="' + n + '"' + extra + ']';
            const opt = layout.options[layout.selectedIndex];
            if (desc && opt) desc.textContent = opt.dataset.desc || '';
        }
        layout.addEventListener('change', update);
        limit.addEventListener('input', update);
        box.querySelectorAll('.tf-sc-show').forEach(function (cb) { cb.addEventListener('change', update); });
    });

    /* ── Toggle connection sections on Add New Page ── */
    document.querySelectorAll('.tf-toggle-btn').forEach(button => {
        button.addEventListener('click', function () {
            const target = document.getElementById(this.dataset.target);
            if (target) {
                target.style.display = (target.style.display === 'none' || target.style.display === '') ? 'block' : 'none';
            }
        });
    });

    /* ── Hide/Show Review Content (Admin Debug) ── */
    document.querySelectorAll('.tf-toggle-review').forEach(function (button) {
        button.addEventListener('click', function (e) {
            e.preventDefault();
            const target = document.getElementById(this.dataset.target);
            if (target) {
                if (target.style.display === 'none') {
                    target.style.display = 'block';
                    this.textContent = 'Hide';
                } else {
                    target.style.display = 'none';
                    this.textContent = 'Show';
                }
            }
        });
    });

    /* ── Plugin Delete Dialog — intercept delete on plugins.php ── */
    if (typeof trustfusionAdmin !== 'undefined' && trustfusionAdmin.plugin) {
        const pluginSlug = 'trustfusion'; // folder slug = row id

        // Wait for the row to exist (plugins.php)
        const pluginRow = document.getElementById(pluginSlug);
        if (pluginRow) {
            const deleteLink = pluginRow.querySelector('.delete a');
            if (deleteLink) {
                deleteLink.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    const originalHref = this.href;

                    // Build modal HTML
                    const overlay = document.createElement('div');
                    overlay.id = 'tf-delete-overlay';
                    overlay.innerHTML = `
                        <div id="tf-delete-modal">
                            <h2 style="margin-top:0">🗑️ Delete TrustFusion</h2>
                            <p>Do you also want to <strong>permanently delete all review data</strong> from the database?</p>
                            <p style="color:#6b7280;font-size:13px">This includes all synced reviews, business profiles, and settings.<br>
                            If you choose <em>Keep Data</em>, reinstalling will restore everything.</p>
                            <div style="display:flex;gap:10px;margin-top:20px;flex-wrap:wrap">
                                <button id="tf-del-with-data" class="button button-primary" style="background:#dc2626;border-color:#dc2626">
                                    Delete plugin + all data
                                </button>
                                <button id="tf-del-keep-data" class="button">
                                    Delete plugin only (keep my data)
                                </button>
                                <button id="tf-del-cancel" class="button" style="margin-left:auto">
                                    Cancel
                                </button>
                            </div>
                            <p id="tf-del-msg" style="margin-top:12px;color:#6b7280;font-size:13px;display:none">Processing…</p>
                        </div>
                    `;

                    // Overlay styles
                    Object.assign(overlay.style, {
                        position: 'fixed', inset: '0', background: 'rgba(0,0,0,.55)',
                        zIndex: '999999', display: 'flex', alignItems: 'center', justifyContent: 'center'
                    });

                    // Modal styles
                    const modal = overlay.querySelector('#tf-delete-modal');
                    Object.assign(modal.style, {
                        background: '#fff', borderRadius: '8px', padding: '28px 32px',
                        maxWidth: '480px', width: '90%', boxShadow: '0 8px 40px rgba(0,0,0,.3)',
                        fontFamily: 'inherit'
                    });

                    document.body.appendChild(overlay);

                    function closeModal() {
                        overlay.remove();
                    }

                    function proceed(removeData) {
                        const msg = document.getElementById('tf-del-msg');
                        msg.style.display = 'block';
                        msg.textContent = 'Saving preference…';

                        // Disable buttons
                        ['tf-del-with-data', 'tf-del-keep-data', 'tf-del-cancel'].forEach(id => {
                            const btn = document.getElementById(id);
                            if (btn) btn.disabled = true;
                        });

                        const formData = new FormData();
                        formData.append('action', 'trustfusion_set_delete_pref');
                        formData.append('nonce', trustfusionAdmin.nonce);
                        formData.append('remove_data', removeData ? '1' : '0');

                        fetch(trustfusionAdmin.ajaxurl, { method: 'POST', body: formData })
                            .then(res => res.json())
                            .then(() => {
                                msg.textContent = 'Deleting plugin…';
                                window.location.href = originalHref;
                            })
                            .catch(() => {
                                // Even if AJAX fails, proceed with deletion (no data removal)
                                window.location.href = originalHref;
                            });
                    }

                    document.getElementById('tf-del-with-data').addEventListener('click', () => proceed(true));
                    document.getElementById('tf-del-keep-data').addEventListener('click', () => proceed(false));
                    document.getElementById('tf-del-cancel').addEventListener('click', closeModal);

                    // Click outside to cancel
                    overlay.addEventListener('click', function (e) {
                        if (e.target === overlay) closeModal();
                    });
                });
            }
        }
    }

});

/* ── Manage Reviews: hide/show toggle ── */
jQuery(function ($) {
    var $table = $('#tf-manage-reviews-table');
    if (!$table.length || typeof trustfusionAdmin === 'undefined') return;

    $table.on('click', '.tf-admin-toggle-btn', function () {
        var $btn     = $(this);
        var reviewId = $btn.data('review-id');
        var placeId  = $btn.data('place-id');
        var $row     = $btn.closest('tr');

        $btn.prop('disabled', true).text('…');

        $.post(trustfusionAdmin.ajaxurl, {
            action:    'trustfusion_toggle_hidden_review',
            nonce:     trustfusionAdmin.toggleReviewNonce,
            review_id: reviewId,
            place_id:  placeId,
        }, function (res) {
            if (!res.success) {
                $btn.prop('disabled', false).text('Error');
                return;
            }
            var nowHidden = (res.data.action === 'hidden');
            $btn.prop('disabled', false).text(nowHidden ? 'Show' : 'Hide');
            $row.css('opacity', nowHidden ? '0.5' : '1');
            $row.find('.tf-status-label')
                .css('color', nowHidden ? '#dc2626' : '#16a34a')
                .text(nowHidden ? 'Hidden' : 'Visible');
        });
    });
});

/* ── Add New: business search + connect ── */
jQuery(function ($) {
    var $input = $('#tf-search-input');
    if (!$input.length || typeof trustfusionAdmin === 'undefined') return;

    var i18n    = trustfusionAdmin.i18n || {};
    var AJAX    = trustfusionAdmin.ajaxurl;
    var timer   = null;
    var $wrap   = $('#tf-search-wrap');
    var $drop   = $('#tf-search-results');
    var $spin   = $('#tf-search-spinner');
    var $card   = $('#tf-biz-card');

    $input.on('focus', function(){ $wrap.css('border-color','#4f46e5'); })
          .on('blur',  function(){ setTimeout(function(){ $wrap.css('border-color','#e5e7eb'); }, 200); });

    $input.on('input', function(){
        clearTimeout(timer);
        var q = $.trim($(this).val());
        if (q.length < 3) { $drop.hide().empty(); return; }
        timer = setTimeout(function(){ doSearch(q); }, 400);
    });

    function doSearch(q){
        $spin.show(); $drop.hide().empty();
        $.post(AJAX, { action:'trustfusion_search_places', nonce:trustfusionAdmin.searchPlacesNonce, q:q }, function(res){
            $spin.hide();
            if (!res.success || !res.data || !res.data.length){
                $drop.html('<div style="padding:14px 16px;color:#6b7280;font-size:14px">' + escH(i18n.noResults || 'No results found.') + '</div>').show();
                return;
            }
            var html = '';
            $.each(res.data, function(i, p){
                var stars = '';
                if (p.rating > 0){
                    var full = Math.round(p.rating);
                    for(var s=0;s<5;s++) stars += '<span style="color:'+(s<full?'#f59e0b':'#d1d5db')+'">★</span>';
                    stars += ' <strong>'+p.rating.toFixed(1)+'</strong> <span style="color:#9ca3af">('+p.total.toLocaleString()+')</span>';
                }
                html += '<div class="tf-result" tabindex="0"'+
                    ' data-pid="'+escH(p.place_id)+'"'+
                    ' data-name="'+escH(p.name)+'"'+
                    ' data-addr="'+escH(p.address)+'"'+
                    ' data-rating="'+p.rating+'"'+
                    ' data-total="'+p.total+'"'+
                    ' style="padding:12px 16px;cursor:pointer;border-bottom:1px solid #f3f4f6;transition:background .15s">'+
                    '<div style="font-weight:600;font-size:14px;color:#111827">'+escH(p.name)+'</div>'+
                    '<div style="font-size:12px;color:#6b7280;margin-top:2px">'+escH(p.address)+'</div>'+
                    (stars ? '<div style="font-size:12px;margin-top:4px">'+stars+'</div>' : '')+
                    '</div>';
            });
            $drop.html(html).show();
        });
    }

    $(document).on('mouseenter','.tf-result',function(){ $(this).css('background','#f9fafb'); })
               .on('mouseleave','.tf-result',function(){ $(this).css('background',''); })
               .on('click','.tf-result', selectResult)
               .on('keydown','.tf-result',function(e){ if(e.key==='Enter'||e.key===' ') selectResult.call(this,e); });

    function selectResult(){
        var p = $(this).data();
        $drop.hide().empty();
        $input.val(p.name);
        $('#tf-place-id').val(p.pid);
        $('#tf-biz-name').val(p.name);
        $('#tf-biz-addr').val(p.addr);
        $('#tf-biz-rating').val(p.rating);
        $('#tf-biz-total').val(p.total);

        $('#tf-card-name').text(p.name);
        $('#tf-card-address').text(p.addr);

        var stars = '';
        if(p.rating>0){
            var f=Math.round(p.rating);
            for(var s=0;s<5;s++) stars+='<span style="color:'+(s<f?'#f59e0b':'#d1d5db')+'">★</span>';
            stars+=' <strong>'+p.rating.toFixed(1)+'</strong> <span style="color:#9ca3af">Based on '+p.total.toLocaleString()+' Google reviews</span>';
        }
        $('#tf-card-rating').html(stars);
        $card.show();
    }

    $('#tf-card-clear').on('click', function(){
        $card.hide();
        $input.val('').focus();
        $('#tf-place-id,#tf-biz-name,#tf-biz-addr,#tf-biz-rating,#tf-biz-total').val('');
    });

    $(document).on('click', function(e){
        if(!$(e.target).closest('#tf-search-wrap,#tf-search-results').length) $drop.hide();
    });

    var $connectBtn = $('#tf-connect-btn');
    var origBtnHtml = $connectBtn.html();

    $connectBtn.on('click', function(){
        var pid = $('#tf-place-id').val();
        if (!pid) return;

        $connectBtn.prop('disabled', true).text(i18n.connecting || 'Connecting…');
        $('#tf-connect-error').hide().text('');

        $.ajax({
            url:     AJAX,
            method:  'POST',
            timeout: 90000,
            data: {
                action:   'trustfusion_connect_place',
                nonce:    trustfusionAdmin.connectPlaceNonce,
                place_id: pid,
                name:     $('#tf-biz-name').val(),
                address:  $('#tf-biz-addr').val(),
                rating:   $('#tf-biz-rating').val(),
                total:    $('#tf-biz-total').val()
            }
        })
        .done(function(res){
            if (res && res.success) {
                window.location.href = res.data.redirect;
            } else {
                var msg = (res && res.data && res.data.message) ? res.data.message : (i18n.connectFailed || 'Connection failed. Please try again.');
                $connectBtn.prop('disabled', false).html(origBtnHtml);
                $('#tf-connect-error').text(msg).show();
            }
        })
        .fail(function(){
            $connectBtn.prop('disabled', false).html(origBtnHtml);
            $('#tf-connect-error').text(i18n.requestFailed || 'Request failed. Please try again.').show();
        });
    });

    function escH(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    /* Manual Place ID entry */
    $('#tf-manual-toggle').on('click', function(){
        var $mwrap = $('#tf-manual-wrap');
        $mwrap.toggle();
        if ($mwrap.is(':visible')) $('#tf-manual-pid').focus();
    });

    $('#tf-manual-connect').on('click', function(){
        var pid = $.trim($('#tf-manual-pid').val());
        if (!pid) { $('#tf-manual-error').text(i18n.enterPlaceId || 'Please enter a Place ID.').show(); return; }
        $('#tf-manual-error').hide();
        var $btn = $(this);
        $btn.prop('disabled', true).text(i18n.connecting || 'Connecting…');

        $.ajax({
            url:     AJAX,
            method:  'POST',
            timeout: 90000,
            data: { action:'trustfusion_connect_place', nonce:trustfusionAdmin.connectPlaceNonce, place_id:pid, name:'', address:'', rating:0, total:0 }
        })
        .done(function(res){
            if (res && res.success) {
                window.location.href = res.data.redirect;
            } else {
                var msg = (res && res.data && res.data.message) ? res.data.message : (i18n.checkPlaceId || 'Connection failed. Check the Place ID and try again.');
                $('#tf-manual-error').text(msg).show();
                $btn.prop('disabled', false).text(i18n.connect || 'Connect');
            }
        })
        .fail(function(){
            $('#tf-manual-error').text(i18n.requestTimedOut || 'Request timed out. Please try again.').show();
            $btn.prop('disabled', false).text(i18n.connect || 'Connect');
        });
    });

    // Allow pressing Enter in the Place ID field to trigger connect
    $('#tf-manual-pid').on('keydown', function(e){ if (e.key === 'Enter') $('#tf-manual-connect').trigger('click'); });
});

// Overview: pick a business logo from the media library, then save the form.
jQuery(function ($) {
    $(document).on('click', '.tf-logo-pick', function () {
        var $form = $(this).closest('.tf-logo-form');
        var frame = wp.media({
            title: trustfusionAdmin.i18n.chooseLogo,
            button: { text: trustfusionAdmin.i18n.useLogo },
            library: { type: 'image' },
            multiple: false
        });
        frame.on('select', function () {
            $form.find('.tf-logo-id').val(frame.state().get('selection').first().id);
            $('<input type="hidden" name="trustfusion_save_logo" value="1">').appendTo($form);
            $form.trigger('submit');
        });
        frame.open();
    });
});
