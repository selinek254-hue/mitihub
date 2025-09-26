// Offline queue for school monitoring logs
(function(window){
  const key = 'mh_offline_logs';

  function loadQueue(){
    try { return JSON.parse(localStorage.getItem(key) || '[]'); } catch(e){ return []; }
  }
  function saveQueue(q){ localStorage.setItem(key, JSON.stringify(q)); }

  function enqueueLog(log){
    const q = loadQueue();
    q.push(Object.assign({}, log, { offline_guid: log.offline_guid || crypto.randomUUID?.() || String(Date.now()) }));
    saveQueue(q);
  }

  async function sync(){
    if (!navigator.onLine) return;
    const q = loadQueue();
    if (!q.length) return;
    for (let i=0; i<q.length; i++){
      const item = q[i];
      try {
        await MHAPI.json('/app.php?action=submit-log', 'POST', item);
        q.splice(i,1); i--; // remove
      } catch(e){
        // stop on first failure to retry later
        break;
      }
    }
    saveQueue(q);
  }

  window.addEventListener('online', sync);

  window.OfflineLogs = { enqueueLog, sync, loadQueue };
})(window);
