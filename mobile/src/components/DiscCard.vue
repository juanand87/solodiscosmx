<script setup>
import { RouterLink } from 'vue-router';
import Icon from './Icon.vue';
import { money,formatLabel } from '../domain';
import { isFavorite,toggleFavorite } from '../state';
import { imageFailed,openExternal } from '../links';
defineProps({item:Object,saved:Boolean});
</script>
<template><article class="disc-card">
  <RouterLink :to="`/disco/${item.id}/${item.format}`" class="card-cover" :aria-label="`${item.artist} — ${item.title}`"><span class="record-placeholder" aria-hidden="true"></span><img v-if="item.image" :src="item.image" alt="" loading="lazy" referrerpolicy="no-referrer" @error="imageFailed"><span class="format-pill">{{ formatLabel(item.format) }}</span><span v-if="item.percent" class="discount-pill">−{{ item.percent.toLocaleString('es-MX') }}%</span></RouterLink>
  <button class="favorite" :class="{active:isFavorite(item)}" :aria-label="isFavorite(item)?'Quitar de favoritos':'Guardar en favoritos'" :aria-pressed="isFavorite(item)" @click="toggleFavorite(item)"><Icon name="heart" :size="20"/></button>
  <div class="card-copy"><strong class="card-artist">{{ item.artist }}</strong><RouterLink :to="`/disco/${item.id}/${item.format}`" class="card-title">{{ item.title }}</RouterLink><span v-if="item.store" class="card-store">{{ item.store }}</span><div class="card-prices"><strong>{{ money(item.price) }}</strong><s v-if="item.initial_price">{{ money(item.initial_price) }}</s></div><small v-if="saved">Precio guardado; comprueba el actual</small><small v-else>+ envío</small>
  <button v-if="item.offer_id" class="card-link" @click="openExternal(item.url)">Ver oferta <Icon name="external" :size="14"/></button><RouterLink v-else class="card-link" :to="`/disco/${item.id}/${item.format}`">{{ item.stores>1?`Comparar ${item.stores} tiendas`:'Ver disponibilidad' }} <Icon name="arrow" :size="14"/></RouterLink>
  <button v-if="item.history_url" class="text-button" @click="openExternal(item.history_url)">Historial de precios</button></div>
</article></template>
