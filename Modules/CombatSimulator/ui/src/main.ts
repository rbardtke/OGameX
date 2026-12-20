// The combat simulator page of the CombatSimulator module.
import { createApp } from 'vue'
import './style.css'
import { applyGameUnits } from './ogamex'
import App from './App.vue'

// The game's unit values first: everything else reads the unit table.
applyGameUnits()
createApp(App).mount('#app')
