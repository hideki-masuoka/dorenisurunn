import { mount } from 'svelte';
import './styles/global.css';
import App from './App.svelte';
import { readInitialData } from './lib/initialData';

const target = document.getElementById('app');
if (!target) {
  throw new Error('Mount target #app not found.');
}

const data = readInitialData();

mount(App, {
  target,
  props: { data },
});
