const csvPanel = document.getElementById('csv');
if (csvPanel && window.Vue) {
    Vue.createApp({
        data() { return { selected: 'students' }; },
        mounted() { document.getElementById('type-label').hidden = false; }
    }).mount(csvPanel);
}
