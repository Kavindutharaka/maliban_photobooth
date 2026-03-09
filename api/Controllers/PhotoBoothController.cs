using Microsoft.AspNetCore.Mvc;
using Microsoft.Data.SqlClient;
using System.Data;
using System.Text.RegularExpressions;
using api.Models;

namespace api.Controllers
{
    [Route("api/[controller]")]
    [ApiController]
    public class PhotoBoothController : ControllerBase
    {
        private readonly string _dbcon;
        private readonly string _imgDir;

        public PhotoBoothController(IConfiguration cfg, IWebHostEnvironment env)
        {
            _dbcon  = cfg["DBCon"]!;
            // capture_img is inside wwwroot so it's accessible as a static file too
            _imgDir = Path.Combine(env.WebRootPath, "capture_img");
        }

        // POST api/photobooth/save
        // Body: { nm, tp, finalImg }
        [HttpPost("save")]
        public ActionResult Save([FromBody] SaveRequest req)
        {
            // ── Sanitise ──────────────────────────────────────────────
            var nm = Regex.Replace(req.Nm.Trim(), @"[^\w\s\-]", "");
            var tp = Regex.Replace(req.Tp, @"\D", "");

            if (nm.Length < 2 || tp.Length < 10)
                return BadRequest(new { success = false, error = "Invalid name or phone" });

            // ── Save image file ───────────────────────────────────────
            var imgSaved = false;
            var safeName = Regex.Replace(nm, @"\s+", "_");
            var filename = $"{safeName}_{tp}.png";
            var imgPath  = "capture_img/" + filename;

            try
            {
                if (!Directory.Exists(_imgDir))
                    Directory.CreateDirectory(_imgDir);

                if (!string.IsNullOrEmpty(req.FinalImg) && req.FinalImg.Contains("base64,"))
                {
                    var b64   = req.FinalImg[(req.FinalImg.IndexOf("base64,") + 7)..];
                    var bytes = Convert.FromBase64String(b64);
                    System.IO.File.WriteAllBytes(Path.Combine(_imgDir, filename), bytes);
                    imgSaved = true;
                }
            }
            catch (Exception ex)
            {
                Console.WriteLine($"[PhotoBooth] Image save error: {ex.Message}");
            }

            // ── Sri Lanka time (UTC+5:30) ─────────────────────────────
            var slZone  = TimeZoneInfo.FindSystemTimeZoneById("Sri Lanka Standard Time");
            var slNow   = TimeZoneInfo.ConvertTimeFromUtc(DateTime.UtcNow, slZone);

            // ── DB insert — SP first, direct INSERT fallback ──────────
            var dbSaved  = false;
            var dbError  = string.Empty;

            try
            {
                using var con = new SqlConnection(_dbcon);
                con.Open();

                // Try stored procedure (same pattern as MasterController)
                using var cmd = new SqlCommand("sp_p_booth_insert", con)
                {
                    CommandType = CommandType.StoredProcedure
                };
                cmd.Parameters.AddWithValue("@name",       nm);
                cmd.Parameters.AddWithValue("@tp",         tp);
                cmd.Parameters.AddWithValue("@img_path",   imgPath);
                cmd.Parameters.AddWithValue("@created_at", slNow);
                cmd.ExecuteNonQuery();
                dbSaved = true;
            }
            catch (Exception spEx)
            {
                // SP might not exist yet — fall back to direct INSERT
                Console.WriteLine($"[PhotoBooth] SP error (trying direct insert): {spEx.Message}");
                try
                {
                    using var con = new SqlConnection(_dbcon);
                    con.Open();
                    using var cmd = new SqlCommand(
                        "INSERT INTO dbo.p_booth (name, tp, img_path, created_at) " +
                        "VALUES (@name, @tp, @img_path, @created_at)", con);
                    cmd.Parameters.AddWithValue("@name",       nm);
                    cmd.Parameters.AddWithValue("@tp",         tp);
                    cmd.Parameters.AddWithValue("@img_path",   imgPath);
                    cmd.Parameters.AddWithValue("@created_at", slNow);
                    cmd.ExecuteNonQuery();
                    dbSaved = true;
                }
                catch (Exception insEx)
                {
                    dbError = insEx.Message;
                    Console.WriteLine($"[PhotoBooth] Direct insert error: {dbError}");
                }
            }

            return Ok(new
            {
                success  = imgSaved || dbSaved,
                imgSaved,
                dbSaved,
                filename,
                dbError
            });
        }
    }
}
