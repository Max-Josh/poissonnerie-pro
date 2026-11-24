// ============================================================
//  Program.cs — Version finale unifiée (Phase 1+2+3)
//  ASP.NET Core 8 · JWT · SignalR · CORS · Swagger · QuestPDF
// ============================================================
using System.Text;
using Microsoft.AspNetCore.Authentication.JwtBearer;
using Microsoft.IdentityModel.Tokens;
using Microsoft.OpenApi.Models;
using PoissonneriePro.Data;
using PoissonneriePro.Hubs;
using PoissonneriePro.Services;

var builder = WebApplication.CreateBuilder(args);

// ---- Controllers ----
builder.Services.AddControllers().AddJsonOptions(o => {
    o.JsonSerializerOptions.PropertyNamingPolicy = null;
    o.JsonSerializerOptions.WriteIndented        = false;
});

// ---- SignalR (temps réel Phase 3) ----
builder.Services.AddSignalR(opt => {
    opt.EnableDetailedErrors      = builder.Environment.IsDevelopment();
    opt.MaximumReceiveMessageSize = 32 * 1024;
    opt.ClientTimeoutInterval     = TimeSpan.FromSeconds(60);
    opt.KeepAliveInterval         = TimeSpan.FromSeconds(15);
});

// ---- CORS — autorise le frontend PHP (localhost) ----
var allowedOrigins = builder.Configuration
    .GetSection("Cors:AllowedOrigins").Get<string[]>()
    ?? new[] { "http://localhost", "http://localhost:80", "http://localhost/poissonnerie" };

builder.Services.AddCors(opt =>
    opt.AddPolicy("PhpFrontend", p =>
        p.WithOrigins(allowedOrigins)
         .AllowAnyHeader()
         .AllowAnyMethod()
         .AllowCredentials()));   // Obligatoire pour SignalR WebSocket

// ---- JWT Authentication ----
var jwtKey = builder.Configuration["Jwt:Key"]
    ?? throw new InvalidOperationException("Jwt:Key manquante dans appsettings.json");

builder.Services.AddAuthentication(JwtBearerDefaults.AuthenticationScheme)
    .AddJwtBearer(opt => {
        opt.TokenValidationParameters = new TokenValidationParameters {
            ValidateIssuer           = true,
            ValidateAudience         = true,
            ValidateLifetime         = true,
            ValidateIssuerSigningKey = true,
            ValidIssuer              = builder.Configuration["Jwt:Issuer"],
            ValidAudience            = builder.Configuration["Jwt:Audience"],
            IssuerSigningKey = new SymmetricSecurityKey(Encoding.UTF8.GetBytes(jwtKey)),
            ClockSkew        = TimeSpan.Zero,
        };
        // SignalR envoie le token en query-string pour les WebSockets
        // Le frontend PHP peut aussi utiliser un cookie de session
        opt.Events = new JwtBearerEvents {
            OnMessageReceived = ctx => {
                // 1. Query-string (SignalR)
                var qsToken = ctx.Request.Query["access_token"].ToString();
                if (!string.IsNullOrEmpty(qsToken) &&
                    ctx.HttpContext.Request.Path.StartsWithSegments("/hubs"))
                    ctx.Token = qsToken;
                // 2. Cookie (interop PHP)
                if (string.IsNullOrEmpty(ctx.Token))
                    ctx.Token = ctx.Request.Cookies["poissonnerie_token"];
                return Task.CompletedTask;
            }
        };
    });

builder.Services.AddAuthorization();

// ---- Services métier ----
builder.Services.AddSingleton<DatabaseService>();     // Phase 2 — accès BDD
builder.Services.AddScoped<AuthService>();            // Phase 2 — JWT login
builder.Services.AddSingleton<PdfReportService>();    // Phase 2 — QuestPDF
builder.Services.AddSingleton<ConnectionTracker>();   // Phase 3 — suivi connexions
builder.Services.AddScoped<SignalRNotifier>();         // Phase 3 — push notifications
builder.Services.AddScoped<ExcelService>();           // Phase 3 — import/export Excel

// ---- Services en arrière-plan ----
builder.Services.AddHostedService<StockAlertService>();    // Phase 2 — alertes email
builder.Services.AddHostedService<KpisBroadcastService>(); // Phase 3 — push KPIs 30s

// ---- Swagger / OpenAPI ----
builder.Services.AddEndpointsApiExplorer();
builder.Services.AddSwaggerGen(c => {
    c.SwaggerDoc("v1", new OpenApiInfo {
        Title       = "Poissonnerie Pro API",
        Version     = "v3.0",
        Description = "API complète — REST · SignalR · PDF · Excel · Alertes email",
        Contact     = new OpenApiContact {
            Name  = "Support",
            Email = "admin@poissonnerie.ci"
        }
    });
    c.AddSecurityDefinition("Bearer", new OpenApiSecurityScheme {
        Description  = "JWT Bearer. Format : Bearer {token}",
        Name         = "Authorization",
        In           = ParameterLocation.Header,
        Type         = SecuritySchemeType.Http,
        Scheme       = "bearer",
        BearerFormat = "JWT"
    });
    c.AddSecurityRequirement(new OpenApiSecurityRequirement {{
        new OpenApiSecurityScheme {
            Reference = new OpenApiReference {
                Type = ReferenceType.SecurityScheme,
                Id   = "Bearer"
            }
        },
        Array.Empty<string>()
    }});
});

// ---- Logging ----
builder.Logging.ClearProviders();
builder.Logging.AddConsole();
if (builder.Environment.IsDevelopment())
    builder.Logging.AddDebug();

var app = builder.Build();

// ---- Pipeline HTTP ----
if (app.Environment.IsDevelopment()) {
    app.UseSwagger();
    app.UseSwaggerUI(c => {
        c.SwaggerEndpoint("/swagger/v1/swagger.json", "Poissonnerie Pro API v3");
        c.RoutePrefix = "swagger";
    });
}

app.UseCors("PhpFrontend");
app.UseAuthentication();
app.UseAuthorization();
app.MapControllers();

// ---- Hub SignalR ----
app.MapHub<PoissonnerieHub>("/hubs/poissonnerie");

// ---- Route racine ----
app.MapGet("/", () => new {
    Application = "Poissonnerie Pro API",
    Version     = "3.0.0",
    Status      = "Running",
    Features    = new[] {
        "REST API (auth, produits, ventes, rapports, fournisseurs, utilisateurs)",
        "SignalR temps réel",
        "PDF QuestPDF (factures + rapports mensuels)",
        "Import/Export Excel ClosedXML",
        "Alertes email automatiques MailKit",
        "Swagger UI disponible sur /swagger"
    },
    Endpoints = new {
        Swagger  = "/swagger",
        SignalR  = "/hubs/poissonnerie",
        Auth     = "/api/auth/login",
        Dashboard= "/api/dashboard/stats"
    }
});

app.Run();
