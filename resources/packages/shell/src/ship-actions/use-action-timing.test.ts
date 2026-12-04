import { act, renderHook } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { useActionTiming } from './use-action-timing';

afterEach(() => vi.useRealTimers());
it('waits at expiry, resets for a new checkpoint, and releases its timer when inactive', () => {
	vi.useFakeTimers();
	vi.setSystemTime(new Date('2026-12-02T12:00:00Z'));
	const { result, rerender, unmount } = renderHook(
		({ deadline, active }) => useActionTiming(deadline, active, 60),
		{
			initialProps: {
				deadline: '2026-12-02T12:01:00Z' as string | null,
				active: true,
			},
		}
	);
	act(() => vi.advanceTimersByTime(60000));
	expect(result.current).toEqual({ remaining: 0, progress: 100 });
	rerender({ deadline: '2026-12-02T12:02:00Z', active: true });
	expect(result.current).toEqual({ remaining: 60, progress: 0 });
	rerender({ deadline: null, active: false });
	expect(result.current).toEqual({ remaining: 0, progress: undefined });
	expect(vi.getTimerCount()).toBe(0);
	unmount();
});
