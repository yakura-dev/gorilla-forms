import { mount } from 'svelte';
import './styles/main.scss';
import App from './App.svelte';

const target = document.getElementById('yakura-gorilla-forms-app');

if (target) {
  mount(App, { target });
}
