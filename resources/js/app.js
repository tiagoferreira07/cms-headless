/**
 * The client's site (resources/views/site and resources/views/blocks). Each part has its own file:
 * the header and its menu in ./site/header.js, the Slideshow block in ./site/slideshow.js.
 */
import { setUpHeaders } from './site/header.js';
import { setUpSlideshows } from './site/slideshow.js';

setUpHeaders();
setUpSlideshows();
