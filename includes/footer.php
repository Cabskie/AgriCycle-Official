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
<script>
document.querySelectorAll('[data-password-toggle]').forEach(button=>{
  const input=document.getElementById(button.dataset.passwordToggle);
  if(!input)return;
  button.addEventListener('click',()=>{
    const showPassword=input.type==='password';
    input.type=showPassword?'text':'password';
    button.textContent=showPassword?'Hide':'Show';
    button.setAttribute('aria-label',showPassword?'Hide password':'Show password');
    button.setAttribute('aria-pressed',String(showPassword));
  });
});
</script>
<script>
const registerPhone=document.getElementById('registerPhone');
if(registerPhone){
  const setPhoneLength=()=>{
    const value=registerPhone.value;
    const maxLength=value.startsWith('+')?13:(value.startsWith('6')?12:11);
    if(value.length>maxLength)registerPhone.value=value.slice(0,maxLength);
  };
  registerPhone.addEventListener('input',setPhoneLength);
  setPhoneLength();
}
</script>
</body></html>
