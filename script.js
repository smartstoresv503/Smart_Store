document.addEventListener('DOMContentLoaded', () => {
    const contenedor = document.getElementById("lista-1");
    const lista = document.querySelector('#lista-carrito tbody');
    const loadMoreBtn = document.getElementById('load-more');
    const input = document.getElementById("buscador");
    const btn = document.getElementById("btn-buscar");
    const finalizarBtn = document.getElementById('finalizar-compra');
    const vaciarBtn = document.getElementById('vaciar-carrito');
    const totalCarrito = document.getElementById('total-carrito');
    const verProductosBtn = document.getElementById('ver-productos');
    const listaVisual = document.getElementById('lista-visual');
    const contadorCarrito = document.getElementById('contador-carrito');

    let currentItem = 8;
    let productos = [];
    let carritoItems = {};

    // === Cargar productos desde PHP ===
    async function cargarProductos() {
        try {
            const res = await fetch('productos.php');
            productos = await res.json();
            if (contenedor) {
                contenedor.innerHTML = '';
                mostrarProductos(0, currentItem);
                loadMoreBtn.style.display = productos.length > currentItem ? 'block' : 'none';
            }
        } catch (e) {
            console.error('Error al cargar productos:', e);
            if (contenedor) contenedor.innerHTML = '<p style="color:red;">Error al cargar productos.</p>';
        }
    }

    // === Mostrar productos ===
    function mostrarProductos(start, end) {
        for (let i = start; i < end && i < productos.length; i++) {
            const p = productos[i];
            const div = document.createElement("div");
            div.className = "box";
            div.innerHTML = `
                <img src="${p.img}" alt="${p.nombre}">
                <div class="product-txt">
                    <h3>${p.nombre}</h3>
                    <p>Calidad premium</p>
                    <p class="precio">$${parseFloat(p.precio).toFixed(2)}</p>
                    <div class="cantidad">
                        <button class="btn-cantidad btn-restar" data-id="${p.id}">-</button>
                        <span class="num-cantidad" data-id="${p.id}">1</span>
                        <button class="btn-cantidad btn-sumar" data-id="${p.id}">+</button>
                    </div>
                    <button class="agregar-carrito btn-3"
                        data-id="${p.id}"
                        data-nombre="${p.nombre}"
                        data-precio="${p.precio}"
                        data-img="${p.img}">Agregar al carrito</button>
                </div>`;
            contenedor.appendChild(div);
        }
    }

    // === Agregar producto al carrito ===
    function agregarAlCarrito(box) {
        const botonAgregar = box.querySelector('.agregar-carrito');
        const id = botonAgregar.dataset.id;
        const cantidadSpan = box.querySelector('.num-cantidad');
        let cantidad = parseInt(cantidadSpan.innerText) || 1;

        const nombre = botonAgregar.dataset.nombre;
        const precio = parseFloat(botonAgregar.dataset.precio);
        const imagen = botonAgregar.dataset.img;

        if (carritoItems[id]) {
            carritoItems[id].cantidad += cantidad;
        } else {
            carritoItems[id] = { id, nombre, precio, imagen, cantidad };
        }

        cantidadSpan.innerText = '1';
        guardarCarritoLocalStorage();
        renderizarCarrito();
    }

    // === Renderizar carrito ===
    function renderizarCarrito() {
        if (lista) lista.innerHTML = '';
        let total = 0;
        let cantidadTotal = 0;

        Object.values(carritoItems).forEach(item => {
            total += item.precio * item.cantidad;
            cantidadTotal += item.cantidad;

            if (lista) {
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td><img src="${item.imagen}" width="50"></td>
                    <td>${item.nombre}</td>
                    <td>$${item.precio.toFixed(2)}</td>
                    <td>${item.cantidad}</td>
                    <td><button class="btn-eliminar" data-id="${item.id}">❌</button></td>
                `;
                lista.appendChild(row);
            }
        });

        if (totalCarrito) totalCarrito.textContent = `Total: $${total.toFixed(2)}`;
        if (contadorCarrito) contadorCarrito.textContent = cantidadTotal;

        const hayProductos = Object.keys(carritoItems).length > 0;
        if (finalizarBtn) finalizarBtn.style.display = hayProductos ? 'inline-block' : 'none';
        if (verProductosBtn) verProductosBtn.style.display = hayProductos ? 'inline-block' : 'none';
    }

    // === Guardar y cargar LocalStorage ===
    function guardarCarritoLocalStorage() {
        localStorage.setItem("carrito", JSON.stringify(carritoItems));
    }

    function cargarCarritoLocalStorage() {
        const guardado = localStorage.getItem("carrito");
        if (guardado) carritoItems = JSON.parse(guardado);
        renderizarCarrito();
    }

    // === Vaciar carrito ===
    function vaciarCarrito() {
        carritoItems = {};
        guardarCarritoLocalStorage();
        renderizarCarrito();
    }

    // === Eliminar producto ===
    document.addEventListener('click', e => {
        if (e.target.classList.contains('btn-eliminar')) {
            const id = e.target.dataset.id;
            delete carritoItems[id];
            guardarCarritoLocalStorage();
            renderizarCarrito();
        }
    });

    // === Eventos ===
    loadMoreBtn?.addEventListener('click', () => {
        const nuevoTope = currentItem + 4;
        mostrarProductos(currentItem, nuevoTope);
        currentItem = nuevoTope;
        if (currentItem >= productos.length) loadMoreBtn.style.display = 'none';
    });

    document.addEventListener('click', e => {
        if (e.target.classList.contains('btn-sumar')) {
            const span = e.target.closest('.box').querySelector('.num-cantidad');
            span.innerText = parseInt(span.innerText) + 1;
        }
        if (e.target.classList.contains('btn-restar')) {
            const span = e.target.closest('.box').querySelector('.num-cantidad');
            let cantidad = parseInt(span.innerText);
            if (cantidad > 1) span.innerText = cantidad - 1;
        }
        if (e.target.classList.contains('agregar-carrito')) {
            e.preventDefault();
            agregarAlCarrito(e.target.closest('.box'));
        }
        if (e.target.id === 'vaciar-carrito') {
            e.preventDefault();
            vaciarCarrito();
        }
    });

    // === Búsqueda de productos ===
    btn?.addEventListener('click', e => {
        e.preventDefault();
        const termino = input.value.trim().toLowerCase();
        if (!termino) return;
        window.location.href = `productos.html?buscar=${encodeURIComponent(termino)}`;
    });

    // === Inicializar ===
    cargarProductos();
    cargarCarritoLocalStorage();
});
