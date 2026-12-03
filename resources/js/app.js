import { createApp } from 'vue';
import App from './App.vue';
import router from './router';
// Читает данные запуска мини-приложения MAX из адреса до того, как роутер начнёт работу.
import './lib/max';

createApp(App).use(router).mount('#app');
