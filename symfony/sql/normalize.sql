SELECT
    VendorID::INTEGER AS vendor_id,
    tpep_pickup_datetime::TIMESTAMP AS pickup_at,
    tpep_dropoff_datetime::TIMESTAMP AS dropoff_at,
    passenger_count::INTEGER AS passenger_count,
    trip_distance::DOUBLE AS trip_distance,
    PULocationID::INTEGER AS pickup_zone_id,
    DOLocationID::INTEGER AS dropoff_zone_id,
    payment_type::INTEGER AS payment_type,
    fare_amount::DOUBLE AS fare_amount,
    tip_amount::DOUBLE AS tip_amount,
    total_amount::DOUBLE AS total_amount,
    cbd_congestion_fee::DOUBLE AS cbd_congestion_fee
FROM monthly_files
