import { Vector2 } from 'three';
import { EffectComposer } from 'three/addons/postprocessing/EffectComposer.js';
import { RenderPass } from 'three/addons/postprocessing/RenderPass.js';
import { UnrealBloomPass } from 'three/addons/postprocessing/UnrealBloomPass.js';
import { OutputPass } from 'three/addons/postprocessing/OutputPass.js';

export function createBloom(renderer, scene, camera, { mobile }) {
    const composer = new EffectComposer(renderer);
    composer.addPass(new RenderPass(scene, camera));
    const bloom = new UnrealBloomPass(new Vector2(window.innerWidth, window.innerHeight), mobile ? 0.6 : 0.85, 0.55, 0.1);
    composer.addPass(bloom);
    composer.addPass(new OutputPass());
    return composer;
}
