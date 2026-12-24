(function(){'use strict';var root=document.documentElement;root.classList.remove('no-js');root.classList.add('js');var nav=document.querySelector('[data-site-nav]'),toggle=document.querySelector('[data-nav-toggle]'),wide=window.matchMedia('(min-width:1101px)'),reduce=window.matchMedia('(prefers-reduced-motion:reduce)');function setNav(open,focus){if(!nav||!toggle)return;nav.dataset.open=String(open);toggle.setAttribute('aria-expanded',String(open));toggle.setAttribute('aria-label',open?'收起主导航':'展开主导航');document.body.classList.toggle('nav-is-open',open&&!wide.matches);if(focus)toggle.focus()}if(toggle)toggle.addEventListener('click',function(){setNav(toggle.getAttribute('aria-expanded')!=='true')});if(nav){nav.addEventListener('click',function(event){if(event.target.closest('a')&&!wide.matches)setNav(false)});nav.querySelectorAll('[data-nav-item]').forEach(function(item,index){var button=item.querySelector('[data-submenu-toggle]'),list=item.querySelector('.nav-submenu');if(!button||!list)return;if(!list.children.length){button.remove();list.remove();return}list.id='nav-submenu-'+index;button.setAttribute('aria-controls',list.id);button.addEventListener('click',function(){var open=item.dataset.open!=='true';item.dataset.open=String(open);button.setAttribute('aria-expanded',String(open));button.setAttribute('aria-label',(open?'收起':'展开')+(item.querySelector('.nav-link').textContent||'')+'子栏目')})});var home=nav.querySelector('.nav-item:first-child .nav-link');if(home){try{if(new URL(home.href).pathname===location.pathname)home.parentElement.classList.add('is-current')}catch(ignore){}}}function resized(){setNav(false);if(nav)nav.querySelectorAll('[data-nav-item]').forEach(function(item){item.dataset.open='false';var button=item.querySelector('[data-submenu-toggle]');if(button)button.setAttribute('aria-expanded','false')})}if(wide.addEventListener)wide.addEventListener('change',resized);else wide.addListener(resized);var searches=document.querySelectorAll('.header-search');searches.forEach(function(details){details.addEventListener('toggle',function(){if(details.open){var input=details.querySelector('input[type=search]');if(input)input.focus()}})});document.addEventListener('click',function(event){searches.forEach(function(details){if(details.open&&!details.contains(event.target))details.open=false});if(nav&&!nav.contains(event.target)&&toggle&&!toggle.contains(event.target)){nav.querySelectorAll('[data-nav-item]').forEach(function(item){item.dataset.open='false';var button=item.querySelector('[data-submenu-toggle]');if(button)button.setAttribute('aria-expanded','false')})}});document.addEventListener('keydown',function(event){if(event.key!=='Escape')return;var handled=false;searches.forEach(function(details){if(details.open){details.open=false;details.querySelector('summary').focus();handled=true}});if(nav){nav.querySelectorAll('[data-nav-item][data-open=true]').forEach(function(item){item.dataset.open='false';var button=item.querySelector('[data-submenu-toggle]');if(button){button.setAttribute('aria-expanded','false');if(item.contains(document.activeElement))button.focus()}handled=true});if(toggle&&toggle.getAttribute('aria-expanded')==='true'){setNav(false,true);handled=true}}if(handled)event.preventDefault()});document.querySelectorAll('.category-nav').forEach(function(section){var inner=section.querySelector('.container');if(!inner||!inner.children.length)section.hidden=true});document.querySelectorAll('img[data-image-fallback]').forEach(function(img){function fallback(){if(img.dataset.fallbackAttempted==='true'){img.classList.add('image-unavailable');return}img.dataset.fallbackAttempted='true';var source=img.dataset.imageFallback;if(source&&img.getAttribute('src')!==source)img.src=source;else img.classList.add('image-unavailable')}img.addEventListener('error',fallback);if(img.complete&&img.naturalWidth===0)fallback()});var stage=document.getElementById('product-main-image');document.querySelectorAll('[data-product-image]').forEach(function(button){button.addEventListener('click',function(){if(!stage)return;var source=button.dataset.productImage;if(!source)return;stage.removeAttribute('data-fallback-attempted');stage.src=source;stage.alt=button.dataset.productAlt||stage.alt;document.querySelectorAll('[data-product-image]').forEach(function(other){other.setAttribute('aria-pressed',String(other===button))})})});document.querySelectorAll('[data-message-form] .form-row').forEach(function(row,index){var label=row.querySelector('.form-label'),fields=row.querySelectorAll('input:not([type=hidden]),select,textarea');if(!label||label.htmlFor||!fields.length)return;if(fields.length===1&&fields[0].type!=='radio'&&fields[0].type!=='checkbox'){if(!fields[0].id)fields[0].id='message-field-'+index;label.htmlFor=fields[0].id}else{label.id='message-label-'+index;var group=row.querySelector('.form-control');if(group){group.setAttribute('role','group');group.setAttribute('aria-labelledby',label.id)}}});var back=document.querySelector('[data-back-top]'),queued=false;if(back){function showBack(){back.hidden=window.scrollY<450;queued=false}window.addEventListener('scroll',function(){if(!queued){queued=true;window.requestAnimationFrame(showBack)}},{passive:true});back.addEventListener('click',function(){window.scrollTo({top:0,behavior:reduce.matches?'auto':'smooth'})});showBack()}})();

// Advertising and product groups stay usable as links when scripts are disabled.
(() => {
    const banner = document.querySelector('.spotlight');
    if (!banner) return;
    const slides = [...banner.querySelectorAll('.slide')];
    const controls = banner.querySelector('.slide-controls');
    banner.hidden = slides.length === 0;
    if (slides.length > 1) {
        let current = 0, timer;
        let playing = !matchMedia('(prefers-reduced-motion:reduce)').matches;
        const [prev, pause, next] = controls.querySelectorAll('button');
        controls.hidden = false;
        function show(offset) {
            current = (current + offset + slides.length) % slides.length;
            slides.forEach((slide,i) => slide.hidden = i !== current);
            clearTimeout(timer);
            if (playing && !document.hidden) timer = setTimeout(() => show(1),6000);
            pause.textContent = playing ? 'Ⅱ' : '▶';
            pause.setAttribute('aria-label', playing ? '暂停轮播' : '继续轮播');
        }
        prev.onclick = () => show(-1);
        next.onclick = () => show(1);
        pause.onclick = () => { playing = !playing; show(0); };
        document.addEventListener('visibilitychange', () => show(0));
        show(0);
    }
    const selectors = [...document.querySelectorAll('.product-select a')];
    const groups = selectors.map(a => document.getElementById(a.getAttribute('aria-controls')));
    if (!groups.every(Boolean)) return;
    function select(index) {
        selectors.forEach((a,i) => {
            a.setAttribute('aria-expanded',String(i === index));
            groups[i].hidden = i !== index;
        });
    }
    selectors.forEach((a,i) => a.onclick = event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        select(i);
    });
    select(0);
})();

(() => {
    const dialog = document.querySelector('.photo-viewer');
    if (!dialog) return;
    const main = document.querySelector('#product-main-image');
    const links = [...document.querySelectorAll('.image-gallery figure a')];
    const photos = main ? [...document.querySelectorAll('[data-product-image]')].map(button =>
        [button.dataset.productImage, button.dataset.productAlt || main.alt]
    ) : links.map(a => [a.href, a.closest('figure').querySelector('figcaption').textContent]);
    if (main && !photos.some(([src]) => src === main.getAttribute('src'))) photos.unshift([main.getAttribute('src'), main.alt]);
    if (!photos.length) return;
    const img = dialog.querySelector('img');
    let current = 0;
    function show(index) {
        current = (index + photos.length) % photos.length;
        [img.src, img.alt] = photos[current];
        dialog.querySelector('figcaption').textContent = (current + 1) + ' / ' + photos.length + '   ' + img.alt;
        if (!dialog.open) dialog.showModal();
    }
    if (main) document.querySelector('[data-enlarge]').onclick = () => show(Math.max(0,photos.findIndex(([src]) => src === main.getAttribute('src'))));
    links.forEach((a,i) => a.onclick = e => { e.preventDefault(); show(i); });
    dialog.querySelector('[data-close]').onclick = () => dialog.close();
    dialog.querySelector('[data-next]').onclick = () => show(current+1);
    dialog.querySelector('[data-prev]').onclick = () => show(current-1);
    if (photos.length === 1) dialog.querySelectorAll('[data-prev],[data-next]').forEach(button => button.hidden = true);
    dialog.onkeydown = e => {
        if (e.key === 'ArrowLeft') show(current-1);
        if (e.key === 'ArrowRight') show(current+1);
    };
})();
