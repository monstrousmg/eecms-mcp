module.exports = {
  content: ['src/**/*.{jsx,js}', '../mmg_eecms/views/dashboard.php'],
  prefix: 'mmg-',
  important: '#mmg-mcp-app',
  darkMode: ['selector', '.mmg-dark'],
  corePlugins: { preflight: false },
};
