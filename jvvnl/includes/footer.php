<p class="portal-attribution no-print" role="note">Developed by AO Office Jhalawar &nbsp;|&nbsp; Created by engr_pr@nay#purohit</p>
</main>
</div>
<script>
(function () {
  var btn = document.getElementById('sbMenuToggle');
  if (!btn) return;
  btn.addEventListener('click', function (e) {
    e.stopPropagation();
    var open = document.body.classList.toggle('sidebar-open');
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    btn.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
  });
  document.addEventListener('click', function (e) {
    if (!document.body.classList.contains('sidebar-open')) return;
    var side = document.querySelector('.sidebar');
    if (side && !side.contains(e.target) && !btn.contains(e.target)) {
      document.body.classList.remove('sidebar-open');
      btn.setAttribute('aria-expanded', 'false');
      btn.setAttribute('aria-label', 'Open navigation menu');
    }
  });
})();
</script>
</body>
</html>
