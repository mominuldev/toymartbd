import { configure } from '@testing-library/react';

// AUDIT F-5: under CPU contention (a shared 2-vCPU CI runner, or a parallel local run) the
// default 1 s for findBy*/waitFor timed out 28 of 1,013 tests that pass on an idle machine.
// 3 s still fails fast on a real regression.
configure({ asyncUtilTimeout: 3000 });
