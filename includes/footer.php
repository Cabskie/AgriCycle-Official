<footer class="footer"><div class="container d-flex justify-content-between"><span>© <?=date('Y')?> AgriCycle</span><span>For Tanauan, Leyte</span></div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(()=> {
  const toggles=document.querySelectorAll('.theme-toggle');
  if(!toggles.length)return;
  const applyTheme=(theme,save)=>{
    document.documentElement.dataset.theme=theme;
    const nextTheme=theme==='dark'?'light':'dark';
    const label='Switch to '+nextTheme+' mode';
    toggles.forEach(toggle=>{
      toggle.setAttribute('aria-label',label);
      toggle.title=label;
      toggle.querySelector('span').textContent=theme==='dark'?'☀':'☾';
    });
    if(save){try{localStorage.setItem('agricycle-theme',theme);}catch(error){}}
  };
  applyTheme(document.documentElement.dataset.theme==='dark'?'dark':'light',false);
  toggles.forEach(toggle=>toggle.addEventListener('click',()=>applyTheme(document.documentElement.dataset.theme==='dark'?'light':'dark',true)));
})();
</script>
</body></html>
