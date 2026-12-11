import type { Transition } from 'motion-v';

export const KARIGORI_EASE = [0.22, 1, 0.36, 1] as const;

export const subtleTransition = (delay = 0, duration = 0.22): Transition => ({
    duration,
    delay,
    ease: KARIGORI_EASE,
});

/** Cap stagger so longer grids/lists never feel sluggish. */
export const staggerDelay = (index: number, step = 0.035, max = 0.21): number =>
    Math.min(Math.max(index, 0) * step, max);

export const navPillTransition: Transition = {
    type: 'spring',
    stiffness: 420,
    damping: 36,
};

export const subtleViewport = { once: true, amount: 0.12 } as const;

export const subtleFadeInitial = { opacity: 0 } as const;
export const subtleFadeAnimate = { opacity: 1 } as const;
export const subtleFadeExit = { opacity: 0 } as const;

export const subtleLiftInitial = { opacity: 0, y: 6 } as const;
export const subtleLiftAnimate = { opacity: 1, y: 0 } as const;
export const subtleLiftExit = { opacity: 0, y: -4 } as const;

export const alertInitial = { opacity: 0, y: -4 } as const;
export const alertAnimate = { opacity: 1, y: 0 } as const;
export const alertExit = { opacity: 0, y: -4 } as const;

export const svgDrawInitial = { pathLength: 0, opacity: 0 } as const;
export const svgDrawAnimate = { pathLength: 1, opacity: 1 } as const;
export const svgDrawTransition = (
    delay = 0.1,
    duration = 0.45,
): Transition => ({
    pathLength: { duration, delay, ease: KARIGORI_EASE },
    opacity: { duration: 0.15, delay },
});

export const subtlePress = { scale: 0.99 } as const;
export const subtleHover = { y: -2 } as const;
