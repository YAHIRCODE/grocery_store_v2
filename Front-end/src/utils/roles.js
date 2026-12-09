// Pantalla de inicio de cada rol. El Dashboard solo lo puede leer el
// Administrador (la API responde 403 a los demás), así que cada rol aterriza
// en la pantalla que usa todo el día.
const HOME_BY_ROLE = {
  Administrador: '/dashboard',
  Cajero: '/pos',
  Almacenista: '/inventory',
};

export const homeFor = (user) => HOME_BY_ROLE[user?.role?.name] || '/pos';
