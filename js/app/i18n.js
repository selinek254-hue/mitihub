// Simple i18n utility. Default locale: Swahili
(function(window){
  const dict = {
    sw: {
      login_title: 'Ingia MitiHub',
      email: 'Barua pepe',
      phone: 'Simu',
      password: 'Nenosiri',
      login: 'Ingia',
      request_otp: 'Omba OTP',
      verify_otp: 'Thibitisha OTP',
      code: 'Msimbo',
      register: 'Jisajili',
      role: 'Nafasi',
      sponsor: 'Mfadhili',
      school: 'Shule',
      admin: 'Msimamizi',
      name: 'Jina',
      submit: 'Wasilisha',
      logout: 'Ondoka',
      dashboard: 'Dashibodi',
      adopt_trees: 'Adoptisha Miti',
      my_adoptions: 'Mitungi Yangu',
      submit_logs: 'Tuma Taarifa',
      my_logs: 'Taarifa Zangu',
      leaderboards: 'Viongozi',
      users: 'Watumiaji',
      approvals: 'Uthibitisho',
      species: 'Aina za Miti',
      announcements: 'Matangazo',
      badges: 'Beji',
      reports: 'Ripoti',
    },
    en: {
      login_title: 'Sign in to MitiHub',
      email: 'Email',
      phone: 'Phone',
      password: 'Password',
      login: 'Login',
      request_otp: 'Request OTP',
      verify_otp: 'Verify OTP',
      code: 'Code',
      register: 'Register',
      role: 'Role',
      sponsor: 'Sponsor',
      school: 'School',
      admin: 'Admin',
      name: 'Name',
      submit: 'Submit',
      logout: 'Logout',
      dashboard: 'Dashboard',
      adopt_trees: 'Adopt Trees',
      my_adoptions: 'My Adoptions',
      submit_logs: 'Submit Logs',
      my_logs: 'My Logs',
      leaderboards: 'Leaderboards',
      users: 'Users',
      approvals: 'Approvals',
      species: 'Species',
      announcements: 'Announcements',
      badges: 'Badges',
      reports: 'Reports',
    }
  };

  const storeKey = 'mh_locale';

  function getLocale(){
    return localStorage.getItem(storeKey) || 'sw';
  }
  function setLocale(loc){
    localStorage.setItem(storeKey, loc);
    document.dispatchEvent(new CustomEvent('localeChanged', { detail: { locale: loc } }));
  }
  function t(key){
    const loc = getLocale();
    return (dict[loc] && dict[loc][key]) || dict['en'][key] || key;
  }
  function applyTranslations(root=document){
    root.querySelectorAll('[data-i18n]').forEach(el => {
      const key = el.getAttribute('data-i18n');
      el.textContent = t(key);
    });
  }

  document.addEventListener('DOMContentLoaded', ()=> applyTranslations());
  document.addEventListener('localeChanged', ()=> applyTranslations());

  window.I18N = { t, setLocale, getLocale, applyTranslations };
})(window);
