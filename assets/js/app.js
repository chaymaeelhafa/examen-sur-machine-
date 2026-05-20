// ══════════════════════════════════════════════════════════════════════════
// PARTIE 4.1 — CHARGEMENT DES ÉVÉNEMENTS
// ══════════════════════════════════════════════════════════════════════════
async function loadEvents() {
    const keyword = document.getElementById('search-input') ? document.getElementById('search-input').value : '';
    const category = document.getElementById('filter-cat') ? document.getElementById('filter-cat').value : '';
    const hasPlaces = document.getElementById('filter-places') ? document.getElementById('filter-places').value === '1' : false;

    showSkeletons();

    try {
        // Construire l'URL avec les paramètres
        let url = 'api/events.php?';
        if (keyword) url += `keyword=${encodeURIComponent(keyword)}&`;
        if (category) url += `category=${encodeURIComponent(category)}&`;
        if (hasPlaces) url += `has_places=1&`;
        url += `tab=${STATE.currentTab}`;

        const response = await fetch(url);
        
        if (!response.ok) throw new Error('HTTP ' + response.status);

        const data = await response.json();

        if (data.success && data.data) {
            renderEventCards(data.data);
        } else {
            showGridError(data.error ?? 'Aucun événement trouvé.');
        }
    } catch (err) {
        console.error('[loadEvents]', err);
        showToast('Impossible de charger les événements.', 'error');
        showGridError('Erreur de connexion au serveur.');
    }
}