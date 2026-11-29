<?php
/**
 * config/class_scope_filter.php
 * -----------------------------------------------------------
 * সাইটজুড়ে "Class সিলেক্ট করলে শুধু ওই Class-এর Shift ও Section আসবে" — একটা শেয়ার্ড স্ক্রিপ্ট।
 *
 * কীভাবে কাজ করে: পেজের যেকোনো ফর্মে Class + (Shift এবং/অথবা Section) সিলেক্ট থাকলে নিজে থেকে জোড়া চিনে নেয়।
 * নামের ধরন: class_id, shift_id, section_id অথবা f_class, f_shift, f_section, অথবা s_ / from_ / to_ / new_ উপসর্গওয়ালা ইত্যাদি (একই উপসর্গ
 * + একই ফর্ম = একটা জোড়া)। সম্পর্ক academic_sections টেবিল থেকে: Section-এর class_id + shift_id।
 *   - Class বদলালে → Shift তালিকা ছাঁটা হয় (ওই Class-এর Section-এ যে Shift আছে শুধু সেগুলো), Section-ও ছাঁটা হয়
 *   - Shift বদলালে → Section আরও ছাঁটা হয় (ওই Class + Shift-এর Section)
 *   - Class ফাঁকা ("Select Class"/"All") থাকলে কিছুই ছাঁটা হয় না
 * যেসব পেজ নিজের JS/AJAX দিয়ে Section ভরে, তাদের সাথে সংঘর্ষ এড়াতে MutationObserver দিয়ে তাদের পরে আবার ছাঁটা হয়।
 * কোনো ফর্মে বন্ধ করতে চাইলে ফর্মে data-no-class-scope অ্যাট্রিবিউট দিন।
 *
 * ব্যবহারঃ পেজের </body>-এর ঠিক আগে — <?php include __DIR__ . '/../config/class_scope_filter.php'; ?> (নিচে $pdo লাগবে)
 */
$__cs_rows = [];
try {
    require_once __DIR__ . '/branch_scope.php';
    $cs_w = ["status = 'Active'"];
    $cs_p = [];
    if (function_exists('branch_apply_filter')) {
        branch_apply_filter($cs_w, $cs_p);
    }
    $cs_has_branch = (bool) $pdo->query("SHOW COLUMNS FROM academic_sections LIKE 'branch_id'")->fetch();
    $cs_sel = $cs_has_branch
        ? "SELECT id, class_id, COALESCE(shift_id, 0), COALESCE(branch_id, 0) FROM academic_sections WHERE "
        : "SELECT id, class_id, COALESCE(shift_id, 0), 0 FROM academic_sections WHERE ";
    $cs_st = $pdo->prepare($cs_sel . implode(' AND ', $cs_w));
    $cs_st->execute($cs_p);
    foreach ($cs_st->fetchAll(PDO::FETCH_NUM) as $r) {
        $__cs_rows[] = [(int) $r[0], (int) $r[1], (int) $r[2], (int) $r[3]];
    }
} catch (Throwable $e) {
    $__cs_rows = []; // টেবিল না থাকলে (নতুন ইনস্টলেশন) স্ক্রিপ্ট কিছুই করবে না
}
if (!$__cs_rows) { return; }
?>
<script>
(function () {
    // [section_id, class_id, shift_id, branch_id]
    var MAP = <?php echo json_encode($__cs_rows); ?>;

    function isId(v) { return /^[0-9]+$/.test(String(v)) && Number(v) > 0; }

    function shouldAutoSelectSingle(sel) {
        if (!sel || sel.multiple || sel.disabled || sel.dataset.autoSelect === 'off') { return false; }
        if (sel.required || sel.dataset.autoSelect === 'on') { return true; }
        var ph = sel.options && sel.options[0] ? String(sel.options[0].textContent || '').trim() : '';
        if (/(all|সব|সকল|any|none|combined|কোনো)/i.test(ph)) { return false; }
        return /(select|সিলেক্ট|বেছে নিন|choose)/i.test(ph);
    }

    // ---- ফর্ম অনুযায়ী জোড়া খোঁজা ----
    var forms = [];
    var groups = {};
    document.querySelectorAll('select[name]').forEach(function (el) {
        if (el.multiple) { return; }
        var m = el.name.match(/^(.*?)(branch|class|shift|section)(?:_id)?$/);
        if (!m) { return; }
        var form = el.form;
        if (form && form.hasAttribute('data-no-class-scope')) { return; }
        var fi = form ? forms.indexOf(form) : -2;
        if (form && fi === -1) { forms.push(form); fi = forms.length - 1; }
        var key = fi + '|' + m[1];
        (groups[key] = groups[key] || {})[m[2]] = el;
    });

    Object.keys(groups).forEach(function (k) {
        var g = groups[k];
        if (!g['class'] || !(g.shift || g.section)) { return; }
        wire(g);
    });

    function wire(g) {
        var busy = false;
        var stash = {}; // select => { order: [value], opts: {value: <option>} } — একবার দেখা সব option মনে রাখা
        function remember(sel) {
            var st = stash[sel.name + '|' + (sel.id || '')] = stash[sel.name + '|' + (sel.id || '')] || { order: [], opts: {} };
            Array.prototype.forEach.call(sel.options, function (o) {
                if (!(o.value in st.opts)) { st.order.push(o.value); }
                st.opts[o.value] = o; // পরে AJAX-এ নতুন option এলে সেটাই সর্বশেষ ধরা হয়
            });
            return st;
        }
        function rebuild(sel, allowed) {
            if (!sel) { return false; }
            var st = remember(sel);
            var cur = sel.value;
            var keep = [];
            st.order.forEach(function (v) {
                var o = st.opts[v];
                if (!isId(v) || allowed === null || allowed[Number(v)]) { keep.push(o); }
            });
            // অপরিবর্তিত হলে DOM ছোঁয়া হবে না (অকারণ ফ্লিকার/ইভেন্ট এড়াতে)
            var same = keep.length === sel.options.length && keep.every(function (o, i) { return sel.options[i] === o; });
            if (!same) {
                var wasDisabled = sel.disabled;
                sel.innerHTML = '';
                keep.forEach(function (o) { sel.appendChild(o); });
                sel.disabled = wasDisabled;
            }
            var stillThere = keep.some(function (o) { return o.value === cur; });
            if (stillThere && isId(cur)) {
                sel.value = cur;
            } else {
                var validIds = keep.filter(function (o) { return isId(o.value) && !o.disabled && !o.hidden; });
                if (validIds.length === 1 && shouldAutoSelectSingle(sel)) {
                    sel.value = validIds[0].value;
                    return sel.value !== cur;
                } else if (stillThere) {
                    sel.value = cur;
                } else if (sel.options.length) {
                    sel.selectedIndex = 0; // বাছাই করা মান আর প্রযোজ্য নয় — প্লেসহোল্ডারে ফিরে যাওয়া
                }
            }
            return false;
        }
        function apply() {
            if (busy) { return; }
            busy = true;
            try {
                var bid = g.branch && isId(g.branch.value) ? Number(g.branch.value) : 0;
                var cid = isId(g['class'].value) ? Number(g['class'].value) : 0;
                // ১) Shift — ওই Class (+ Branch) এর Section-এ যে Shift আছে শুধু সেগুলো
                if (g.shift) {
                    var allowShift = null;
                    if (cid || bid) {
                        var s = {}, any = false;
                        MAP.forEach(function (r) {
                            if ((!cid || r[1] === cid) && (!bid || !r[3] || r[3] === bid) && r[2] > 0) {
                                any = true; s[r[2]] = true;
                            }
                        });
                        if (any) { allowShift = s; }
                    }
                    rebuild(g.shift, allowShift);
                }
                // ২) Section — Branch + Class (+ Shift সিলেক্ট থাকলে) মিলিয়ে
                if (g.section) {
                    var sid = g.shift && isId(g.shift.value) ? Number(g.shift.value) : 0;
                    var allowSec = null;
                    if (cid || sid || bid) {
                        var a = {}, anySec = false;
                        MAP.forEach(function (r) {
                            if ((!cid || r[1] === cid) && (!sid || r[2] === sid) && (!bid || !r[3] || r[3] === bid)) {
                                anySec = true; a[r[0]] = true;
                            }
                        });
                        if (cid || sid || anySec) { allowSec = a; }
                    }
                    rebuild(g.section, allowSec);
                }
            } finally { busy = false; }
        }

        if (g.branch) { g.branch.addEventListener('change', apply); }
        g['class'].addEventListener('change', apply);
        if (g.shift) { g.shift.addEventListener('change', apply); }

        // অন্য কোনো স্ক্রিপ্ট (যেমন AJAX) Shift/Section-এর option বদলালে আবার ছাঁটা
        var pending = false;
        var mo = new MutationObserver(function () {
            if (busy || pending) { return; }
            pending = true;
            setTimeout(function () { pending = false; apply(); }, 0);
        });
        [g.shift, g.section].forEach(function (sel) { if (sel) { mo.observe(sel, { childList: true }); } });

        apply(); // পেজ খোলার সময় (সার্ভার-সিলেক্টেড ভ্যালু রেখে)
    }
})();
</script>
