"""Audit-only CDP navigation guard. Never reads credentials or changes application auth."""
import time


def stable_cdp(base):
    class StableCDP(base):
        def call(self, method, params=None):
            if method != 'Page.navigate':
                return super().call(method, params)
            previous = self.js('performance.timeOrigin')
            result = super().call(method, params)
            if result.get('errorText'):
                raise RuntimeError('Browser navigation failed')
            # A ready selector on the old document is insufficient after Page.navigate.
            for _ in range(800):
                try:
                    if self.js('performance.timeOrigin!==' + repr(previous) + ' && document.readyState==="complete"'):
                        return result
                except RuntimeError:
                    pass
                time.sleep(.025)
            raise RuntimeError('New document did not finish loading')

    return StableCDP
