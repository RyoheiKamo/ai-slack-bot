import { useEffect, useState } from "react";
import { useLocation, useNavigate, useSearchParams } from "react-router-dom";
import { fetchFailedJobs } from "../../api/failedJobs";
import FailedJobTable from "../../components/failed-jobs/FailedJobTable";
import type { FailedJob, FailedJobListMeta } from "../../types/failedJob";

export default function FailedJobListPage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const location = useLocation();
  const navigate = useNavigate();
  const appliedQueue = searchParams.get("queue") ?? "";
  const page = Number(searchParams.get("page") ?? "1");
  const [queue, setQueue] = useState(appliedQueue);
  const [failedJobs, setFailedJobs] = useState<FailedJob[]>([]);
  const [meta, setMeta] = useState<FailedJobListMeta | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const notice = (location.state as { notice?: string } | null)?.notice ?? null;

  useEffect(() => {
    let cancelled = false;

    fetchFailedJobs({ page, queue: appliedQueue })
      .then((response) => {
        if (cancelled) return;
        setFailedJobs(response.data);
        setMeta(response.meta);
        setError(null);
      })
      .catch(() => {
        if (cancelled) return;
        setFailedJobs([]);
        setMeta(null);
        setError("失敗ジョブ一覧の取得に失敗しました。");
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [page, appliedQueue]);

  const updateParams = (params: URLSearchParams) => {
    setLoading(true);
    setSearchParams(params);
  };

  const handleSearch = () => {
    const params = new URLSearchParams();

    if (queue) {
      params.set("queue", queue);
    }

    params.set("page", "1");
    updateParams(params);
  };

  const handleClear = () => {
    setQueue("");
    updateParams(new URLSearchParams({ page: "1" }));
  };

  const handlePageChange = (newPage: number) => {
    const params = new URLSearchParams(searchParams);
    params.set("page", String(newPage));
    updateParams(params);
  };

  const dismissNotice = () => {
    navigate(location.pathname + location.search, { replace: true, state: null });
  };

  return (
    <main>
      <h1>失敗ジョブ一覧</h1>

      {notice && (
        <p className="notice" role="status">
          {notice}{" "}
          <button type="button" onClick={dismissNotice}>
            閉じる
          </button>
        </p>
      )}

      <div className="search-form">
        <label>
          Queue
          <input
            value={queue}
            onChange={(event) => setQueue(event.target.value)}
          />
        </label>

        <button type="button" onClick={handleSearch}>
          検索
        </button>

        <button type="button" onClick={handleClear}>
          クリア
        </button>
      </div>

      {loading ? (
        <p>読み込み中...</p>
      ) : error ? (
        <p>{error}</p>
      ) : failedJobs.length === 0 ? (
        <p>失敗したジョブはありません。</p>
      ) : (
        <>
          <FailedJobTable failedJobs={failedJobs} />

          {meta && (
            <div className="pagination">
              <span>
                {meta.current_page} / {meta.last_page}（全{meta.total}件）
              </span>

              <div className="pagination-buttons">
                <button
                  type="button"
                  disabled={meta.current_page <= 1}
                  onClick={() => handlePageChange(meta.current_page - 1)}
                >
                  前へ
                </button>

                <button
                  type="button"
                  disabled={meta.current_page >= meta.last_page}
                  onClick={() => handlePageChange(meta.current_page + 1)}
                >
                  次へ
                </button>
              </div>
            </div>
          )}
        </>
      )}
    </main>
  );
}
