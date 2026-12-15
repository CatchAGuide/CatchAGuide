// require("./bootstrap");
import { initSelfSwiper } from "./modules/selfSwiper";
import { initVacationCardGalleries } from "./modules/vacationCardGallery";
import { initVacationCampFishTags } from "./modules/vacationCampFishTags";
import { initListingGalleryModals } from "./modules/listingGalleryModal";
import { initPageLoader } from "./modules/pageLoader";
import { initBottomNavViewport } from "./modules/bottomNavViewport";
import { initListingMobileBookBar } from "./modules/listingMobileBookBar";
import { initTourBookBarHandoff } from "./modules/tourBookBarHandoff";
import { initScrollReveal } from "./modules/scrollReveal";
import { createIcons, icons } from 'lucide';

window.initListingGalleryModals = initListingGalleryModals;

window.addEventListener("load", () => {
  initSelfSwiper();
});

document.addEventListener('DOMContentLoaded', () => {
  initVacationCardGalleries();
  initVacationCampFishTags();
  initListingGalleryModals();
  initPageLoader();
  initBottomNavViewport();
  initListingMobileBookBar();
  initTourBookBarHandoff();
  initScrollReveal();
  createIcons({ icons });
});