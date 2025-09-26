// MitiHub API client with JWT and refresh support
(function(window){
  const BASE = (() => {
    const parts = location.pathname.split('/').filter(Boolean);
    const root = parts.length ? '/' + parts[0] : '';
    return root + '/api';
  })();

  const storage = {
    get access(){ return localStorage.getItem('mh_access') || ''; },
    set access(v){ localStorage.setItem('mh_access', v || ''); },
    get refresh(){ return localStorage.getItem('mh_refresh') || ''; },
    set refresh(v){ localStorage.setItem('mh_refresh', v || ''); },
    clear(){ this.access=''; this.refresh=''; }
  };

  async function request(path, opts={}){
    const headers = Object.assign({'Content-Type':'application/json'}, opts.headers || {});
    if (storage.access) headers['Authorization'] = 'Bearer ' + storage.access;
    const resp = await fetch(BASE + path, Object.assign({}, opts, { headers }));

    // auto-refresh on 401
    if (resp.status === 401 && storage.refresh && path !== '/auth.php?action=refresh'){
      const refreshed = await refreshToken().catch(()=>null);
      if (refreshed){
        headers['Authorization'] = 'Bearer ' + storage.access;
        return fetch(BASE + path, Object.assign({}, opts, { headers }));
      }
    }
    return resp;
  }

  async function json(path, method, body){
    const resp = await request(path, { method, body: body ? JSON.stringify(body) : undefined });
    const data = await resp.json().catch(()=>({success:false,error:{message:'Invalid JSON response'}}));
    if (!data.success) throw new Error(data.error?.message || 'Request failed');
    return data.data;
  }

  async function refreshToken(){
    const tok = storage.refresh;
    if (!tok) return null;
    const resp = await fetch(BASE + '/auth.php?action=refresh', {
      method: 'POST',
      headers: { 'Content-Type':'application/json' },
      body: JSON.stringify({ refresh_token: tok })
    });
    if (!resp.ok) { storage.clear(); return null; }
    const data = await resp.json();
    if (!data.success) { storage.clear(); return null; }
    storage.access = data.data.access_token;
    return data.data.access_token;
  }

  function setTokens(access, refresh){ storage.access = access; storage.refresh = refresh; }
  function clearTokens(){ storage.clear(); }

  window.MHAPI = { request, json, setTokens, clearTokens, storage };
})(window);
