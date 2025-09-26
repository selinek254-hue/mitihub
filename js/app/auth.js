// Auth flows and role-based redirects
(function(window){
  const storage = MHAPI.storage;

  function decodeJwt(token){
    try {
      const base = token.split('.')[1];
      const json = atob(base.replace(/-/g,'+').replace(/_/g,'/'));
      return JSON.parse(json);
    } catch(e){ return null; }
  }

  function currentUser(){
    if (!storage.access) return null;
    const p = decodeJwt(storage.access);
    if (!p) return null;
    return { id: p.sub, role: p.role, email: p.email, exp: p.exp };
  }

  function requireRole(roles){
    const user = currentUser();
    if (!user){ window.location.href = 'login.html'; return; }
    if (roles && roles.length && !roles.includes(user.role)){
      // redirect to role dashboard
      goToDashboard(user.role);
    }
  }

  function goToDashboard(role){
    if (role === 'admin') window.location.href = 'index.html';
    else if (role === 'sponsor') window.location.href = 'sponsor.html';
    else if (role === 'school') window.location.href = 'school.html';
    else window.location.href = 'login.html';
  }

  async function doPasswordLogin(email, password){
    const data = await MHAPI.json('/auth.php?action=login', 'POST', { email, password });
    MHAPI.setTokens(data.access_token, data.refresh_token);
    goToDashboard(decodeJwt(data.access_token).role);
  }

  async function requestOtp(identifier){
    const body = /@/.test(identifier) ? { email: identifier } : { phone: identifier };
    return MHAPI.json('/auth.php?action=request-otp', 'POST', body);
  }

  async function verifyOtp(identifier, code){
    const body = /@/.test(identifier) ? { email: identifier, code } : { phone: identifier, code };
    const data = await MHAPI.json('/auth.php?action=verify-otp', 'POST', body);
    MHAPI.setTokens(data.access_token, data.refresh_token);
    goToDashboard(decodeJwt(data.access_token).role);
  }

  async function registerUser(payload){
    return MHAPI.json('/auth.php?action=register', 'POST', payload);
  }

  function logout(){ MHAPI.clearTokens(); window.location.href = 'login.html'; }

  function buildMenu(container){
    const user = currentUser();
    if (!user) return;
    const role = user.role;
    const items = [];
    if (role === 'admin'){
      items.push(['index.html', I18N.t('dashboard')]);
      items.push(['admin-approvals.html', I18N.t('approvals')]);
    } else if (role === 'sponsor'){
      items.push(['sponsor.html', I18N.t('dashboard')]);
      items.push(['monetization.html', 'Monetization']);
    } else if (role === 'school'){
      items.push(['school.html', I18N.t('dashboard')]);
      items.push(['monetization.html', 'Monetization']);
    }
    container.innerHTML = items.map(([href, label]) => `<li class="nav-item"><a class="nav-link" href="${href}">${label}</a></li>`).join('');
  }

  window.MHAuth = { currentUser, requireRole, goToDashboard, doPasswordLogin, requestOtp, verifyOtp, registerUser, logout, buildMenu };
})(window);
