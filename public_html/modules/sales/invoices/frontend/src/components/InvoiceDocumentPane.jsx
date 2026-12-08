import { memo, useLayoutEffect, useMemo, useRef } from 'react';
import { bindDocumentSheetFit } from '../../../../orders/frontend/src/utils/fitDocumentSheets.js';

const InvoiceDocumentPane = memo(function InvoiceDocumentPane({ html, fontFamily, className = 'ov-document-wrap' }) {
  const rootRef = useRef(null);
  const style = useMemo(
    () => (fontFamily ? { '--ov-doc-font-stack': fontFamily } : undefined),
    [fontFamily],
  );

  useLayoutEffect(() => {
    return bindDocumentSheetFit(rootRef.current);
  }, [html, className]);

  return (
    <div
      ref={rootRef}
      className={className}
      style={style}
      dangerouslySetInnerHTML={{ __html: html || '' }}
    />
  );
});

export default InvoiceDocumentPane;
